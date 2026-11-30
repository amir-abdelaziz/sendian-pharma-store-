<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Import;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use App\Support\Text;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Two-step Excel import: preview (dry run, nothing written to the catalog)
 * then confirm. Confirmation is bound to the previewed file, the staff member
 * who previewed it and the catalog state it was validated against; it
 * re-validates, applies everything in one transaction and can only run once.
 */
class ImportService
{
    public const PRODUCT_HEADERS = ['name', 'barcode', 'manufacturer', 'agent', 'original_price', 'sale_price', 'category', 'unit', 'is_active'];

    public const BATCH_HEADERS = ['barcode', 'batch_number', 'expiry_date', 'quantity'];

    public const MODES = ['products' => ['create_only', 'upsert'], 'batches' => ['opening_stock']];

    private const TRUE = ['1', 'true', 'yes', 'y', 'نعم'];

    private const FALSE = ['0', 'false', 'no', 'n', 'لا'];

    public function __construct(private CatalogService $catalog, private InventoryService $inventory) {}

    public function preview(UploadedFile $file, string $kind, string $mode, User $actor): Import
    {
        if (! in_array($mode, self::MODES[$kind] ?? [], true)) {
            throw new BusinessRuleException(__('Unknown import mode.'));
        }
        $this->guardArchive($file->getRealPath());
        $path = 'imports/'.Str::uuid()->toString().'.xlsx';
        Storage::disk(config('sendian.uploads.private_disk'))->put($path, file_get_contents($file->getRealPath()));
        $result = $this->analyse($file->getRealPath(), $kind, $mode);

        return Import::create([
            'kind' => $kind,
            'mode' => $mode,
            'actor_id' => $actor->id,
            'token' => Str::random(48),
            'file_path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 150, ''),
            'file_sha256' => hash_file('sha256', $file->getRealPath()),
            'status' => 'previewed',
            'state_fingerprint' => $result['fingerprint'],
            'summary' => $result['summary'],
            'rows' => $result['rows'],
            'errors' => $result['errors'],
        ]);
    }

    /**
     * @param  array<string, array<string, string>>  $mappings  reference type => normalised new name => existing id | 'create'
     */
    public function confirm(Import $import, string $token, User $actor, array $mappings = []): Import
    {
        try {
            return DB::transaction(function () use ($import, $token, $actor, $mappings) {
                $import = Import::lockForUpdate()->findOrFail($import->id);
                if ($import->status === 'applied') {
                    return $import; // duplicate submission: already done, nothing is written twice
                }
                if ($import->status !== 'previewed' || ! hash_equals($import->token, $token) || $import->actor_id !== $actor->id) {
                    throw new BusinessRuleException(__('This import preview can no longer be confirmed. Upload the file again.'), 'not_confirmable');
                }
                if ($import->created_at->lt(now()->subMinutes((int) config('sendian.import.preview_ttl_minutes')))) {
                    throw new BusinessRuleException(__('This preview has expired. Upload the file again.'), 'stale');
                }
                $disk = Storage::disk(config('sendian.uploads.private_disk'));
                $tmp = tempnam(sys_get_temp_dir(), 'imp');
                file_put_contents($tmp, $disk->get($import->file_path));
                try {
                    if (hash_file('sha256', $tmp) !== $import->file_sha256) {
                        throw new BusinessRuleException(__('The stored file does not match the preview.'), 'stale');
                    }
                    // Lock the affected catalog rows, then validate again against the state we are about to change.
                    $barcodes = array_column($import->rows ?? [], 'barcode');
                    Product::whereIn('barcode', $barcodes)->orderBy('id')->lockForUpdate()->get();
                    $fresh = $this->analyse($tmp, $import->kind, $import->mode);
                } finally {
                    @unlink($tmp);
                }
                if ($fresh['fingerprint'] !== $import->state_fingerprint) {
                    throw new BusinessRuleException(__('The catalog changed after this preview was made. Upload the file again to see an up-to-date preview.'), 'stale');
                }
                if ($fresh['errors'] !== []) {
                    throw new BusinessRuleException(__('The file contains errors. Fix them and upload it again.'), 'has_errors');
                }
                $counts = $import->kind === 'products'
                    ? $this->applyProducts($fresh['rows'], $fresh['summary']['new_references'], $mappings, $actor)
                    : $this->applyBatches($fresh['rows'], $actor, $import);
                $import->update(['status' => 'applied', 'applied_at' => now(), 'mappings' => $mappings, 'summary' => array_merge($import->summary ?? [], ['applied' => $counts])]);
                Audit::log('import.applied', $import, null, ['kind' => $import->kind, 'mode' => $import->mode, 'counts' => $counts, 'file' => $import->original_name], null, $actor->id);

                return $import;
            });
        } catch (BusinessRuleException $e) {
            if (in_array($e->reasonCode, ['stale', 'has_errors'], true)) {
                Import::whereKey($import->id)->where('status', 'previewed')->update(['status' => $e->reasonCode === 'stale' ? 'stale' : 'rejected', 'failure_message' => $e->getMessage()]);
                Audit::log('import.rejected', $import, null, ['reason' => $e->reasonCode], $e->getMessage(), $actor->id);
            }
            throw $e;
        } catch (\Throwable $e) {
            // The transaction rolled back: catalog and stock are exactly as before.
            Import::whereKey($import->id)->where('status', 'previewed')->update(['status' => 'failed', 'failure_message' => Str::limit($e->getMessage(), 500)]);
            Audit::log('import.failed', $import, null, null, Str::limit($e->getMessage(), 500), $actor->id);
            throw $e;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, list<array{name: string, key: string}>>  $newReferences
     * @param  array<string, array<string, string>>  $mappings
     * @return array{created: int, updated: int, references_created: int}
     */
    private function applyProducts(array $rows, array $newReferences, array $mappings, User $actor): array
    {
        $resolved = [];
        $createdRefs = 0;
        foreach (CatalogService::REFERENCE_MODELS as $type => $model) {
            foreach ($newReferences[$type] ?? [] as $ref) {
                $choice = $mappings[$type][$ref['key']] ?? 'create';
                if ($choice !== 'create') {
                    $existing = $model::find((int) $choice);
                    if (! $existing) {
                        throw new BusinessRuleException(__('A selected reference record no longer exists.'), 'stale');
                    }
                    $resolved[$type][$ref['key']] = $existing->getKey();
                } else {
                    $resolved[$type][$ref['key']] = $this->catalog->findOrCreateReference($model, $ref['name'])->getKey();
                    $createdRefs++;
                }
            }
        }
        $idFor = function (string $type, ?string $name) use (&$resolved): ?int {
            if ($name === null || $name === '') {
                return null;
            }
            $key = Text::normalize($name);
            $model = CatalogService::REFERENCE_MODELS[$type];

            return $resolved[$type][$key] ??= $model::where('name_normalized', $key)->value('id');
        };
        $created = $updated = 0;
        foreach ($rows as $row) {
            $product = Product::where('barcode', $row['barcode'])->first();
            $data = [];
            foreach (['name', 'unit'] as $f) {
                if ($row[$f] !== null) {
                    $data[$f] = $row[$f];
                }
            }
            foreach (['manufacturer' => 'manufacturers', 'agent' => 'agents', 'category' => 'categories'] as $f => $type) {
                if ($row[$f] !== null) {
                    $data[$f.'_id'] = $idFor($type, $row[$f]);
                }
            }
            foreach (['original_price_minor', 'sale_price_minor', 'is_active'] as $f) {
                if ($row[$f] !== null) {
                    $data[$f] = $row[$f];
                }
            }
            if ($product) {
                // Photos and stock balances are untouched: only the listed fields change.
                $this->catalog->saveProduct($product, $data + ['name' => $product->name], $actor);
                $updated++;
            } else {
                $data['barcode'] = $row['barcode'];
                $data['original_price_minor'] ??= $data['sale_price_minor'];
                $data['is_active'] ??= false;
                $this->catalog->saveProduct(null, $data, $actor);
                $created++;
            }
        }

        return ['created' => $created, 'updated' => $updated, 'references_created' => $createdRefs];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{batches: int, units: int}
     */
    private function applyBatches(array $rows, User $actor, Import $import): array
    {
        $units = 0;
        foreach ($rows as $row) {
            $product = Product::where('barcode', $row['barcode'])->firstOrFail();
            if (InventoryBatch::where('product_id', $product->id)->where('batch_number', $row['batch_number'])->exists()) {
                throw new BusinessRuleException(__('Batch :batch already exists.', ['batch' => $row['batch_number']]), 'stale');
            }
            $this->inventory->receive($product, $row['batch_number'], $row['expiry_date'], $row['quantity'], null, $actor, __('Opening stock import'), $import);
            $units += $row['quantity'];
        }

        return ['batches' => count($rows), 'units' => $units];
    }

    /** Zip-bomb guard: an XLSX is a zip; refuse oversized decompressed content before parsing. */
    private function guardArchive(string $path): void
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw new BusinessRuleException(__('The file is not a valid XLSX workbook.'));
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $zip->close();
        if ($total > (int) config('sendian.import.max_uncompressed_kb') * 1024) {
            throw new BusinessRuleException(__('The workbook is too large when decompressed.'));
        }
    }

    /**
     * Pure validation: reads the workbook and the current catalog, writes nothing.
     *
     * @return array{rows: list<array<string, mixed>>, errors: list<array{row: int, column: string, message: string}>, summary: array<string, mixed>, fingerprint: string}
     */
    public function analyse(string $path, string $kind, string $mode): array
    {
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadEmptyCells(false);
        try {
            $book = $reader->load($path);
        } catch (\Throwable) {
            throw new BusinessRuleException(__('The file is not a valid XLSX workbook.'));
        }
        $sheetName = $kind === 'products' ? 'Products' : 'Batches';
        $sheet = $book->getSheetByName($sheetName) ?? ($book->getSheetCount() === 1 ? $book->getSheet(0) : null);
        if (! $sheet) {
            throw new BusinessRuleException(__('The workbook has no ":sheet" sheet.', ['sheet' => $sheetName]));
        }
        $expected = $kind === 'products' ? self::PRODUCT_HEADERS : self::BATCH_HEADERS;
        $maxRow = $sheet->getHighestDataRow();
        if ($maxRow - 1 > (int) config('sendian.import.max_rows')) {
            throw new BusinessRuleException(__('The file has more than :max rows.', ['max' => config('sendian.import.max_rows')]));
        }
        $columns = [];
        $highestCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        for ($c = 1; $c <= $highestCol; $c++) {
            $header = mb_strtolower(trim((string) $sheet->getCell([$c, 1])->getValue()));
            if (in_array($header, $expected, true) && ! isset($columns[$header])) {
                $columns[$header] = $c;
            }
        }
        $required = $kind === 'products' ? ['barcode'] : self::BATCH_HEADERS;
        $missing = array_diff($kind === 'products' && $mode === 'create_only' ? ['name', 'barcode', 'manufacturer', 'sale_price', 'category', 'unit'] : $required, array_keys($columns));
        if ($missing !== []) {
            throw new BusinessRuleException(__('Missing column(s): :columns', ['columns' => implode(', ', $missing)]));
        }

        $errors = [];
        $raw = [];
        for ($r = 2; $r <= $maxRow; $r++) {
            $values = [];
            $blank = true;
            foreach ($columns as $header => $c) {
                $cell = $sheet->getCell([$c, $r]);
                if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                    $errors[] = ['row' => $r, 'column' => $header, 'message' => __('Formulas are not allowed. Enter a plain value.')];
                    $values[$header] = ['v' => null, 't' => 'formula'];
                    $blank = false;

                    continue;
                }
                $v = $cell->getValue();
                if ($v instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                    $v = $v->getPlainText();
                }
                if (is_string($v)) {
                    $v = trim($v);
                }
                if ($v !== null && $v !== '') {
                    $blank = false;
                }
                $values[$header] = ['v' => $v === '' ? null : $v, 't' => $cell->getDataType(), 'date' => is_numeric($v) && ExcelDate::isDateTime($cell)];
            }
            if (! $blank) {
                $raw[$r] = $values;
            }
        }
        $book->disconnectWorksheets();

        return $kind === 'products' ? $this->analyseProducts($raw, $errors, $mode) : $this->analyseBatches($raw, $errors);
    }

    /**
     * @param  array<int, array<string, array<string, mixed>>>  $raw
     * @param  list<array{row: int, column: string, message: string}>  $errors
     * @return array{rows: list<array<string, mixed>>, errors: list<array{row: int, column: string, message: string}>, summary: array<string, mixed>, fingerprint: string}
     */
    private function analyseProducts(array $raw, array $errors, string $mode): array
    {
        $err = function (int $row, string $column, string $message) use (&$errors) {
            $errors[] = ['row' => $row, 'column' => $column, 'message' => $message];
        };
        $barcodes = [];
        foreach ($raw as $r => $values) {
            $barcodes[$r] = $this->barcode($values['barcode'] ?? null, $r, $err);
        }
        $seen = [];
        foreach ($barcodes as $r => $b) {
            if ($b === null) {
                continue;
            }
            if (isset($seen[$b])) {
                $err($r, 'barcode', __('Duplicate barcode in this file (also on row :row).', ['row' => $seen[$b]]));
                $err($seen[$b], 'barcode', __('Duplicate barcode in this file (also on row :row).', ['row' => $r]));
            } else {
                $seen[$b] = $r;
            }
        }
        $existing = Product::whereIn('barcode', array_values(array_filter($barcodes)))->with(['manufacturer', 'agent', 'category'])->get()->keyBy('barcode');
        $refs = [];
        foreach (CatalogService::REFERENCE_MODELS as $type => $model) {
            $refs[$type] = $model::pluck('name', 'name_normalized')->all();
        }
        $newRefs = ['manufacturers' => [], 'agents' => [], 'categories' => []];
        $rows = [];
        $changes = [];
        $creates = $updates = $unchanged = 0;
        foreach ($raw as $r => $values) {
            $barcode = $barcodes[$r];
            if ($barcode === null) {
                continue;
            }
            $product = $existing[$barcode] ?? null;
            if ($product && $mode === 'create_only') {
                $err($r, 'barcode', __('A product with this barcode already exists (use "Create or update" to change it).'));

                continue;
            }
            $isCreate = $product === null;
            $text = fn (string $col) => isset($values[$col]) && $values[$col]['v'] !== null ? Text::clean((string) $values[$col]['v']) : null;
            $row = ['row' => $r, 'barcode' => $barcode, 'action' => $isCreate ? 'create' : 'update'];
            foreach (['name' => 255, 'unit' => 40] as $col => $max) {
                $row[$col] = $text($col);
                if ($isCreate && $row[$col] === null) {
                    $err($r, $col, __('Required.'));
                } elseif ($row[$col] !== null && mb_strlen($row[$col]) > $max) {
                    $err($r, $col, __('Too long (maximum :max characters).', ['max' => $max]));
                }
            }
            foreach (['manufacturer' => 'manufacturers', 'agent' => 'agents', 'category' => 'categories'] as $col => $type) {
                $row[$col] = $text($col);
                if ($row[$col] === null) {
                    if ($isCreate && $col !== 'agent') {
                        $err($r, $col, __('Required.'));
                    }

                    continue;
                }
                $key = Text::normalize($row[$col]);
                if (! isset($refs[$type][$key]) && ! isset($newRefs[$type][$key])) {
                    $newRefs[$type][$key] = ['name' => $row[$col], 'key' => $key];
                }
            }
            foreach (['original_price' => 'original_price_minor', 'sale_price' => 'sale_price_minor'] as $col => $field) {
                $row[$field] = null;
                $cell = $values[$col] ?? null;
                if (! $cell || $cell['v'] === null) {
                    if ($isCreate && $col === 'sale_price') {
                        $err($r, $col, __('Required.'));
                    }

                    continue;
                }
                $input = is_string($cell['v']) ? $cell['v'] : rtrim(rtrim(number_format((float) $cell['v'], Money::decimals() + 4, '.', ''), '0'), '.');
                $minor = Money::tryParse($input);
                if ($minor === null) {
                    $err($r, $col, __('Enter an amount in :currency with at most :d decimals, for example 12.50.', ['currency' => Money::currency(), 'd' => Money::decimals()]));
                } else {
                    $row[$field] = $minor;
                }
            }
            $row['is_active'] = null;
            if (isset($values['is_active']) && $values['is_active']['v'] !== null) {
                $v = $values['is_active']['v'];
                $s = is_bool($v) ? ($v ? '1' : '0') : mb_strtolower(trim((string) $v));
                if (in_array($s, self::TRUE, true)) {
                    $row['is_active'] = true;
                } elseif (in_array($s, self::FALSE, true)) {
                    $row['is_active'] = false;
                } else {
                    $err($r, 'is_active', __('Use TRUE or FALSE (also accepted: 1/0, yes/no, نعم/لا).'));
                }
            }
            if ($isCreate) {
                $creates++;
            } else {
                $diff = [];
                $compare = [
                    'name' => [$product->name, $row['name']],
                    'unit' => [$product->unit, $row['unit']],
                    'manufacturer' => [$product->manufacturer?->name, $row['manufacturer']],
                    'agent' => [$product->agent?->name, $row['agent']],
                    'category' => [$product->category?->name, $row['category']],
                    'original_price' => [$product->original_price_minor, $row['original_price_minor']],
                    'sale_price' => [$product->sale_price_minor, $row['sale_price_minor']],
                    'is_active' => [$product->is_active, $row['is_active']],
                ];
                foreach ($compare as $field => [$old, $new]) {
                    if ($new === null) {
                        continue; // blank cell on update = keep the current value
                    }
                    $same = in_array($field, ['manufacturer', 'agent', 'category'], true) ? Text::normalize((string) $old) === Text::normalize((string) $new) : $old === $new;
                    if (! $same) {
                        $diff[$field] = ['from' => str_contains($field, 'price') ? Money::toDecimal((int) $old) : $old, 'to' => str_contains($field, 'price') ? Money::toDecimal((int) $new) : $new];
                    }
                }
                if ($diff === []) {
                    $unchanged++;
                } else {
                    $updates++;
                    $changes[] = ['row' => $r, 'barcode' => $barcode, 'name' => $product->name, 'diff' => $diff];
                }
            }
            $rows[] = $row;
        }
        $errorRows = array_unique(array_column($errors, 'row'));
        usort($errors, fn ($a, $b) => [$a['row'], $a['column']] <=> [$b['row'], $b['column']]);

        return [
            'rows' => $rows,
            'errors' => $errors,
            'summary' => [
                'total_rows' => count($raw),
                'creates' => $creates,
                'updates' => $updates,
                'unchanged' => $unchanged,
                'error_rows' => count($errorRows),
                'changes' => array_slice($changes, 0, 500),
                'new_references' => array_map('array_values', $newRefs),
            ],
            'fingerprint' => hash('sha256', json_encode([
                $existing->map(fn (Product $p) => [$p->id, $p->updated_at?->format('U.u')])->sortKeys()->all(),
                array_map(fn ($list) => array_keys($list), $refs),
            ])),
        ];
    }

    /**
     * @param  array<int, array<string, array<string, mixed>>>  $raw
     * @param  list<array{row: int, column: string, message: string}>  $errors
     * @return array{rows: list<array<string, mixed>>, errors: list<array{row: int, column: string, message: string}>, summary: array<string, mixed>, fingerprint: string}
     */
    private function analyseBatches(array $raw, array $errors): array
    {
        $err = function (int $row, string $column, string $message) use (&$errors) {
            $errors[] = ['row' => $row, 'column' => $column, 'message' => $message];
        };
        $rows = [];
        $seen = [];
        $units = 0;
        $barcodes = [];
        foreach ($raw as $r => $values) {
            $barcodes[$r] = $this->barcode($values['barcode'] ?? null, $r, $err);
        }
        $products = Product::whereIn('barcode', array_values(array_filter($barcodes)))->get()->keyBy('barcode');
        $existingBatches = InventoryBatch::whereIn('product_id', $products->pluck('id'))->get()->groupBy('product_id');
        $today = now(config('sendian.timezone'))->toDateString();
        foreach ($raw as $r => $values) {
            $barcode = $barcodes[$r];
            if ($barcode === null) {
                continue;
            }
            $product = $products[$barcode] ?? null;
            if (! $product) {
                $err($r, 'barcode', __('No product has this barcode. Import the product first.'));
            }
            $batch = isset($values['batch_number']['v']) ? Text::clean((string) $values['batch_number']['v']) : '';
            if ($batch === '' || mb_strlen($batch) > 80) {
                $err($r, 'batch_number', __('Required (maximum 80 characters).'));
            }
            $expiry = null;
            $cell = $values['expiry_date'] ?? ['v' => null];
            if ($cell['v'] === null) {
                $err($r, 'expiry_date', __('Required.'));
            } elseif (! empty($cell['date'])) {
                $expiry = ExcelDate::excelToDateTimeObject((float) $cell['v'])->format('Y-m-d');
            } elseif (is_string($cell['v']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $cell['v']) && checkdate((int) substr($cell['v'], 5, 2), (int) substr($cell['v'], 8, 2), (int) substr($cell['v'], 0, 4))) {
                $expiry = $cell['v'];
            } else {
                $err($r, 'expiry_date', __('Use the format YYYY-MM-DD, for example 2027-06-30.'));
            }
            if ($expiry !== null && $expiry <= $today) {
                $err($r, 'expiry_date', __('This batch is already expired.'));
            }
            $qty = $values['quantity']['v'] ?? null;
            if ($qty === null || ! preg_match('/^\d{1,7}$/', (string) (is_float($qty) && floor($qty) == $qty ? (int) $qty : $qty)) || (int) $qty <= 0) {
                $err($r, 'quantity', __('Enter a whole number greater than zero.'));
                $qty = null;
            }
            $key = $barcode.'|'.mb_strtolower($batch);
            if ($batch !== '' && isset($seen[$key])) {
                $err($r, 'batch_number', __('Duplicate batch in this file (also on row :row).', ['row' => $seen[$key]]));
            }
            $seen[$key] ??= $r;
            if ($product && $batch !== '' && ($existingBatches[$product->id] ?? collect())->contains(fn (InventoryBatch $b) => mb_strtolower($b->batch_number) === mb_strtolower($batch))) {
                $err($r, 'batch_number', __('This batch already exists in stock. Use a stock receipt or adjustment instead.'));
            }
            if ($product && $batch !== '' && $expiry && $qty) {
                $rows[] = ['row' => $r, 'barcode' => $barcode, 'product_name' => $product->name, 'batch_number' => $batch, 'expiry_date' => $expiry, 'quantity' => (int) $qty];
                $units += (int) $qty;
            }
        }
        usort($errors, fn ($a, $b) => [$a['row'], $a['column']] <=> [$b['row'], $b['column']]);

        return [
            'rows' => $rows,
            'errors' => $errors,
            'summary' => ['total_rows' => count($raw), 'batches' => count($rows), 'units' => $units, 'error_rows' => count(array_unique(array_column($errors, 'row')))],
            'fingerprint' => hash('sha256', json_encode([
                $products->map(fn (Product $p) => $p->id)->sortKeys()->all(),
                $existingBatches->map(fn ($g) => $g->pluck('batch_number')->sort()->values()->all())->sortKeys()->all(),
            ])),
        ];
    }

    /** @param array<string, mixed>|null $cell */
    private function barcode(?array $cell, int $row, \Closure $err): ?string
    {
        if (! $cell || $cell['v'] === null) {
            if (($cell['t'] ?? null) !== 'formula') {
                $err($row, 'barcode', __('Required.'));
            }

            return null;
        }
        if ($cell['t'] !== DataType::TYPE_STRING && $cell['t'] !== DataType::TYPE_INLINE) {
            $err($row, 'barcode', __('The barcode cell must be formatted as text so leading zeroes are kept.'));

            return null;
        }
        $value = (string) $cell['v'];
        if (! preg_match('/^[0-9A-Za-z-]{1,64}$/', $value)) {
            $err($row, 'barcode', __('Barcodes may contain only digits, letters and hyphens (maximum 64).'));

            return null;
        }

        return $value;
    }

    /** CSV error report, safe to open in a spreadsheet. */
    public function errorReport(Import $import): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\u{FEFF}");
        fputcsv($out, ['row', 'column', 'message']);
        foreach ($import->errors ?? [] as $e) {
            fputcsv($out, [$e['row'], $e['column'], Text::spreadsheetSafe($e['message'])]);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }
}
