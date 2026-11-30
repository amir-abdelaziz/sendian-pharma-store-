<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Import;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Services\CatalogService;
use App\Services\ImportService;
use App\Services\InventoryService;
use App\Services\SpreadsheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    /** @param list<list<mixed>> $rows each cell: scalar (written as text) or ['n' => number] / ['f' => formula] */
    private function xlsx(string $sheet, array $headers, array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $ws = $book->getActiveSheet()->setTitle($sheet);
        $ws->fromArray($headers, null, 'A1');
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $cell = $ws->getCell([$c + 1, $r + 2]);
                is_array($value)
                    ? (isset($value['f']) ? $cell->setValueExplicit($value['f'], DataType::TYPE_FORMULA) : $cell->setValueExplicit($value['n'], DataType::TYPE_NUMERIC))
                    : $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'import.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function products(array $rows): UploadedFile
    {
        return $this->xlsx('Products', ImportService::PRODUCT_HEADERS, $rows);
    }

    public function test_template_download_has_stable_headers_text_barcodes_and_round_trips(): void
    {
        $staff = $this->staff('inventory');
        $response = $this->actingAs($staff)->get('/staff/imports/template')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $book = IOFactory::load($path);
        $this->assertSame(['Instructions', 'Products', 'Batches'], $book->getSheetNames());
        $this->assertSame(ImportService::PRODUCT_HEADERS, $book->getSheetByName('Products')->rangeToArray('A1:I1')[0]);
        $this->assertSame(ImportService::BATCH_HEADERS, $book->getSheetByName('Batches')->rangeToArray('A1:D1')[0]);
        $this->assertSame(DataType::TYPE_STRING, $book->getSheetByName('Products')->getCell('B2')->getDataType());
        $this->assertSame('0001234567890', $book->getSheetByName('Products')->getCell('B2')->getValue());
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $book->getSheetByName('Batches')->getCell('C2')->getValue());

        // The example file itself is a valid import.
        $import = app(ImportService::class)->preview(new UploadedFile($path, 'tpl.xlsx', null, null, true), 'products', 'create_only', $staff);
        $this->assertSame([], $import->errors);
        $this->assertSame(2, $import->summary['creates']);
    }

    public function test_preview_writes_nothing_then_confirm_creates_products_with_leading_zero_barcodes(): void
    {
        $staff = $this->staff('inventory');
        $file = $this->products([
            ['Paracetamol 500', '0001234567890', 'Example Pharma', 'North Agency', '14.00', '12.50', 'Pain relief', 'Box', 'TRUE'],
            ['Vitamin C', '0007', 'example  PHARMA', '', '', ['n' => 30], 'Vitamins', 'Tube', 'no'],
        ]);
        $this->actingAs($staff)->post('/staff/imports', ['kind' => 'products', 'mode' => 'create_only', 'file' => $file])->assertRedirect();
        $import = Import::sole();
        $this->assertSame('previewed', $import->status);
        $this->assertSame(0, Product::count());
        $this->assertSame(0, Manufacturer::count());
        $this->assertSame([2, 0, 0], [$import->summary['creates'], $import->summary['updates'], $import->summary['error_rows']]);
        // "Example Pharma" and "example  PHARMA" are one reference; new references are listed for confirmation.
        $this->assertCount(1, $import->summary['new_references']['manufacturers']);
        $this->assertCount(2, $import->summary['new_references']['categories']);
        $this->actingAs($staff)->get('/staff/imports/'.$import->id)->assertOk()->assertSee('Example Pharma')->assertSee('Create as new')->assertSee('Confirm and apply import');

        $this->actingAs($staff)->post("/staff/imports/{$import->id}/confirm", ['token' => $import->token])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame('applied', $import->fresh()->status);
        $this->assertSame(['0001234567890', '0007'], Product::orderBy('barcode')->pluck('barcode')->all());
        $p = Product::where('barcode', '0007')->sole();
        $this->assertSame([3000, 3000, false, null], [$p->sale_price_minor, $p->original_price_minor, $p->is_active, $p->agent_id]);
        $this->assertSame(1, Manufacturer::count());
        $log = AuditLog::where('action', 'import.applied')->sole();
        $this->assertSame($staff->id, $log->actor_id);
        $this->assertSame(['created' => 2, 'updated' => 0, 'references_created' => 4], $log->after['counts']);

        // Retry / double submit: applied once, nothing duplicated.
        $this->actingAs($staff)->post("/staff/imports/{$import->id}/confirm", ['token' => $import->token])->assertSessionHasNoErrors();
        $this->assertSame(2, Product::count());
        $this->assertSame(1, AuditLog::where('action', 'import.applied')->count());
    }

    public function test_invalid_rows_duplicates_formulas_and_numeric_barcodes_are_reported_per_row_and_column(): void
    {
        $staff = $this->staff('inventory');
        $this->product(1000, null, ['barcode' => '5555']);
        $file = $this->products([
            ['Good', '1001', 'M', '', '10', '9', 'C', 'Box', 'TRUE'],              // row 2 ok
            ['', '1002', 'M', '', '10', '9', 'C', 'Box', ''],                      // row 3: name missing
            ['Dup A', '1003', 'M', '', '10', '9', 'C', 'Box', ''],                 // row 4: duplicate
            ['Dup B', '1003', 'M', '', '10', '9', 'C', 'Box', ''],                 // row 5: duplicate
            ['Bad price', '1004', 'M', '', '10', '9.999', 'C', 'Box', 'maybe'],    // row 6: price + boolean
            ['Formula', '1005', 'M', '', '10', ['f' => '=1+1'], 'C', 'Box', ''],   // row 7: formula
            ['Numeric barcode', ['n' => 123], 'M', '', '10', '9', 'C', 'Box', ''], // row 8: numeric barcode cell
            ['Exists', '5555', 'M', '', '10', '9', 'C', 'Box', ''],                // row 9: exists (create only)
            ['No maker', '1006', '', '', '10', '9', 'C', 'Box', ''],               // row 10
        ]);
        $import = app(ImportService::class)->preview($file, 'products', 'create_only', $staff);
        $errors = collect($import->errors)->map(fn ($e) => $e['row'].':'.$e['column'])->all();
        foreach (['3:name', '4:barcode', '5:barcode', '6:sale_price', '6:is_active', '7:sale_price', '8:barcode', '9:barcode', '10:manufacturer'] as $expected) {
            $this->assertContains($expected, $errors);
        }
        $this->assertNotContains('2:name', $errors);
        $this->assertSame(8, $import->summary['error_rows']);

        $page = $this->actingAs($staff)->get('/staff/imports/'.$import->id)->assertOk();
        $page->assertSee('Formulas are not allowed')->assertSee('Duplicate barcode in this file')->assertDontSee('Confirm and apply import');
        $report = $this->actingAs($staff)->get("/staff/imports/{$import->id}/errors")->assertOk()->getContent();
        $this->assertStringContainsString('row,column,message', $report);
        $this->assertStringContainsString('7,sale_price,', $report);

        // A file with errors can never be applied, even with a valid token.
        $this->actingAs($staff)->post("/staff/imports/{$import->id}/confirm", ['token' => $import->token])->assertSessionHas('error');
        $this->assertSame(1, Product::count());
        $this->assertSame('rejected', $import->fresh()->status);
    }

    public function test_upsert_shows_proposed_changes_and_preserves_photos_stock_and_blank_fields(): void
    {
        $staff = $this->staff('inventory');
        $product = $this->product(1000, 40, ['barcode' => '0042', 'name' => 'Old name', 'unit' => 'Box', 'original_price_minor' => 1500]);
        app(CatalogService::class)->addImage($product, $this->png(), 'photo');
        $file = $this->products([
            ['New name', '0042', '', '', '', '11.00', '', '', ''],
            ['Brand new', '0043', 'Test Maker', '', '', '5.00', 'General', 'Box', 'true'],
        ]);
        $import = app(ImportService::class)->preview($file, 'products', 'upsert', $staff);
        $this->assertSame([], $import->errors);
        $this->assertSame([1, 1], [$import->summary['creates'], $import->summary['updates']]);
        $diff = $import->summary['changes'][0]['diff'];
        $this->assertSame(['from' => 'Old name', 'to' => 'New name'], $diff['name']);
        $this->assertSame(['from' => '10.00', 'to' => '11.00'], $diff['sale_price']);
        $this->assertArrayNotHasKey('unit', $diff);
        $this->actingAs($staff)->get('/staff/imports/'.$import->id)->assertSee('Proposed changes to existing products')->assertSee('Old name')->assertSee('11.00');

        app(ImportService::class)->confirm($import, $import->token, $staff);
        $product->refresh();
        $this->assertSame(['New name', 1100, 1500, 'Box', true], [$product->name, $product->sale_price_minor, $product->original_price_minor, $product->unit, $product->is_active]);
        $this->assertSame(1, $product->images()->count());
        $this->assertSame(40, InventoryBatch::where('product_id', $product->id)->sum('quantity_on_hand'));
        $this->assertSame(1, InventoryMovement::count(), 'a product import creates no stock movement');
        $this->assertSame(2, Product::count());
    }

    public function test_new_reference_can_be_mapped_to_an_existing_record_instead_of_created(): void
    {
        $staff = $this->staff('inventory');
        $existing = app(CatalogService::class)->findOrCreateReference(Manufacturer::class, 'Example Pharma Co');
        app(CatalogService::class)->findOrCreateReference(Category::class, 'General');
        $import = app(ImportService::class)->preview($this->products([['X', '9001', 'Exampel Pharma', '', '', '5', 'General', 'Box', '']]), 'products', 'create_only', $staff);
        $key = $import->summary['new_references']['manufacturers'][0]['key'];
        $this->actingAs($staff)->post("/staff/imports/{$import->id}/confirm", ['token' => $import->token, 'mappings' => ['manufacturers' => [$key => (string) $existing->id]]])->assertSessionHasNoErrors();
        $this->assertSame(1, Manufacturer::count());
        $this->assertSame($existing->id, Product::where('barcode', '9001')->value('manufacturer_id'));
    }

    public function test_confirmation_is_bound_to_the_previewing_staff_member_and_token(): void
    {
        $staff = $this->staff('inventory');
        $other = $this->staff('admin');
        $import = app(ImportService::class)->preview($this->products([['X', '9001', 'M', '', '', '5', 'C', 'Box', '']]), 'products', 'create_only', $staff);
        $this->actingAs($other)->post("/staff/imports/{$import->id}/confirm", ['token' => $import->token])->assertSessionHas('error');
        $this->actingAs($staff)->post("/staff/imports/{$import->id}/confirm", ['token' => 'wrong'])->assertSessionHas('error');
        $this->assertSame(0, Product::count());
        $this->assertSame('previewed', $import->fresh()->status);
        $this->actingAs($other)->get('/staff/imports/'.$import->id)->assertSee('Only the staff member who uploaded this file can confirm it.');
    }

    public function test_a_stale_preview_is_rejected_and_leaves_the_catalog_untouched(): void
    {
        $staff = $this->staff('inventory');
        $product = $this->product(1000, null, ['barcode' => '0042', 'name' => 'Before']);
        $import = app(ImportService::class)->preview($this->products([['After import', '0042', '', '', '', '11.00', '', '', ''], ['New one', '0099', 'Test Maker', '', '', '5', 'General', 'Box', '']]), 'products', 'upsert', $staff);

        // Someone edits the product after the preview was made.
        $this->travel(1)->seconds();
        app(CatalogService::class)->saveProduct($product, ['name' => 'Edited meanwhile', 'sale_price_minor' => 1300], $staff);

        $this->actingAs($staff)->post("/staff/imports/{$import->id}/confirm", ['token' => $import->token])->assertSessionHas('error');
        $this->assertSame('stale', $import->fresh()->status);
        $this->assertSame(['Edited meanwhile', 1300], [$product->fresh()->name, $product->fresh()->sale_price_minor]);
        $this->assertSame(1, Product::count());
        // An old preview also expires on its own.
        $second = app(ImportService::class)->preview($this->products([['Y', '0100', 'Test Maker', '', '', '5', 'General', 'Box', '']]), 'products', 'create_only', $staff);
        $this->travel(config('sendian.import.preview_ttl_minutes') + 1)->minutes();
        try {
            app(ImportService::class)->confirm($second, $second->token, $staff);
            $this->fail('expired preview was applied');
        } catch (BusinessRuleException $e) {
            $this->assertSame('stale', $e->reasonCode);
        }
        $this->assertSame(1, Product::count());
    }

    public function test_a_write_failure_midway_rolls_everything_back(): void
    {
        $staff = $this->staff('inventory');
        $import = app(ImportService::class)->preview($this->products([
            ['One', '7001', 'Maker A', '', '', '5', 'Cat A', 'Box', ''],
            ['Two', '7002', 'Maker B', '', '', '5', 'Cat B', 'Box', ''],
            ['Three', '7003', 'Maker C', '', '', '5', 'Cat C', 'Box', ''],
        ]), 'products', 'create_only', $staff);

        // The third product write fails (simulated storage failure).
        $real = app(CatalogService::class);
        $calls = 0;
        $failing = \Mockery::mock(CatalogService::class)->makePartial();
        $failing->shouldReceive('saveProduct')->andReturnUsing(function (...$args) use ($real, &$calls) {
            if (++$calls === 3) {
                throw new \RuntimeException('disk full');
            }

            return $real->saveProduct(...$args);
        });
        $failing->shouldReceive('findOrCreateReference')->andReturnUsing(fn (...$a) => $real->findOrCreateReference(...$a));
        $service = new ImportService($failing, app(InventoryService::class));
        try {
            $service->confirm($import, $import->token, $staff);
            $this->fail('expected the write failure to surface');
        } catch (\RuntimeException $e) {
            $this->assertSame('disk full', $e->getMessage());
        }
        $this->assertSame(0, Product::count());
        $this->assertSame(0, Manufacturer::count());
        $this->assertSame(0, Category::count());
        $this->assertSame('failed', $import->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'import.failed')->count());
        // A failed import cannot be re-confirmed; the same file can be uploaded again and then applies cleanly.
        $this->actingAs($staff)->post("/staff/imports/{$import->id}/confirm", ['token' => $import->token])->assertSessionHas('error');
        $this->assertSame(0, Product::count());
    }

    public function test_opening_stock_import_creates_movements_and_identifies_duplicate_batches(): void
    {
        $staff = $this->staff('inventory');
        $a = $this->product(1000, null, ['barcode' => '0001']);
        $b = $this->product(1000, null, ['barcode' => '0002']);
        $this->stock($b, 5, 'LOT-EXISTS');
        $future = now()->addYear()->toDateString();

        $bad = app(ImportService::class)->preview($this->xlsx('Batches', ImportService::BATCH_HEADERS, [
            ['0001', 'LOT-A', $future, ['n' => 100]],
            ['0001', 'LOT-A', $future, ['n' => 50]],          // duplicate within the file
            ['0002', 'lot-exists', $future, ['n' => 10]],     // already in stock
            ['0003', 'LOT-X', $future, ['n' => 10]],          // unknown product
            ['0001', 'LOT-B', '30/06/2027', ['n' => 10]],     // wrong date format
            ['0001', 'LOT-C', now()->subDay()->toDateString(), ['n' => 10]], // expired
            ['0001', 'LOT-D', $future, ['n' => 0]],           // quantity
            ['0001', 'LOT-E', $future, ['f' => '=5*5']],      // formula
        ]), 'batches', 'opening_stock', $staff);
        $errors = collect($bad->errors)->map(fn ($e) => $e['row'].':'.$e['column'])->all();
        foreach (['3:batch_number', '4:batch_number', '5:barcode', '6:expiry_date', '7:expiry_date', '8:quantity', '9:quantity'] as $expected) {
            $this->assertContains($expected, $errors);
        }
        $this->actingAs($staff)->get('/staff/imports/'.$bad->id)->assertSee('This batch already exists in stock');

        $this->actingAs($staff)->post('/staff/imports', ['kind' => 'batches', 'mode' => 'opening_stock', 'file' => $this->xlsx('Batches', ImportService::BATCH_HEADERS, [['0001', 'LOT-A', $future, ['n' => 100]], ['0002', 'LOT-NEW', $future, ['n' => 60]]])])->assertRedirect();
        $import = Import::latest('id')->first();
        $this->assertSame(1, InventoryBatch::count(), 'preview wrote nothing');
        $this->actingAs($staff)->post("/staff/imports/{$import->id}/confirm", ['token' => $import->token])->assertSessionHasNoErrors();
        $this->assertSame(100, $a->availableQuantity());
        $this->assertSame(65, $b->availableQuantity());
        $movements = InventoryMovement::where('import_id', $import->id)->get();
        $this->assertCount(2, $movements);
        $this->assertSame([$staff->id], $movements->pluck('actor_id')->unique()->all());
        $this->assertSame('receipt', $movements[0]->type->value);
        // Applying again does not double the stock.
        $this->actingAs($staff)->post("/staff/imports/{$import->id}/confirm", ['token' => $import->token]);
        $this->assertSame(100, $a->availableQuantity());
    }

    public function test_oversized_and_non_xlsx_uploads_are_refused(): void
    {
        $staff = $this->staff('inventory');
        config(['sendian.import.max_rows' => 2]);
        $rows = array_map(fn ($i) => ['P'.$i, '80'.$i, 'M', '', '', '5', 'C', 'Box', ''], range(1, 3));
        $this->actingAs($staff)->post('/staff/imports', ['kind' => 'products', 'mode' => 'create_only', 'file' => $this->products($rows)])->assertSessionHas('error');
        $this->actingAs($staff)->post('/staff/imports', ['kind' => 'products', 'mode' => 'create_only', 'file' => $this->pdf('fake.xlsx')])->assertSessionHasErrors('file');
        config(['sendian.import.max_rows' => 5000, 'sendian.import.max_uncompressed_kb' => 1]);
        $this->actingAs($staff)->post('/staff/imports', ['kind' => 'products', 'mode' => 'create_only', 'file' => $this->products($rows)])->assertSessionHas('error');
        $this->assertSame(0, Import::count());
    }

    public function test_exports_neutralise_formula_like_text(): void
    {
        $response = app(SpreadsheetService::class)->download('x', 'csv', ['name', 'amount'], [['=HYPERLINK("http://evil")', 1250], ['+1 (555)', 5]], [1]);
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();
        $this->assertStringContainsString("\"'=HYPERLINK", $csv);
        $this->assertStringContainsString("'+1 (555)", $csv);
        $this->assertStringContainsString('12.50', $csv);
    }
}
