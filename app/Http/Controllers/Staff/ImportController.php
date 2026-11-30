<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Import;
use App\Services\CatalogService;
use App\Services\ImportService;
use App\Services\SpreadsheetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function index(): View
    {
        return view('staff.imports.index', ['imports' => Import::with('actor:id,name')->latest('id')->paginate(15)]);
    }

    public function template(SpreadsheetService $sheets): StreamedResponse
    {
        return $sheets->stream($sheets->importTemplate(), 'sendian-import-template.xlsx');
    }

    public function store(Request $request, ImportService $imports): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['products', 'batches'])],
            'mode' => ['required', Rule::in(['create_only', 'upsert', 'opening_stock'])],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:'.config('sendian.import.max_kb')],
        ], [], ['file' => __('Excel file')]);
        $mode = $data['kind'] === 'batches' ? 'opening_stock' : ($data['mode'] === 'opening_stock' ? 'create_only' : $data['mode']);
        $import = $imports->preview($request->file('file'), $data['kind'], $mode, $request->user());

        return redirect()->route('staff.imports.show', $import);
    }

    public function show(Import $import): View
    {
        $existing = [];
        if ($import->kind === 'products' && $import->status === 'previewed') {
            foreach (CatalogService::REFERENCE_MODELS as $type => $model) {
                $existing[$type] = $model::orderBy('name')->get(['id', 'name']);
            }
        }

        return view('staff.imports.show', ['import' => $import, 'existing' => $existing, 'canConfirm' => $import->status === 'previewed' && $import->actor_id === auth()->id() && ($import->errors ?? []) === []]);
    }

    public function confirm(Request $request, Import $import, ImportService $imports): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string'], 'mappings' => ['array'], 'mappings.*' => ['array'], 'mappings.*.*' => ['string', 'max:20']]);
        $imports->confirm($import, $data['token'], $request->user(), $data['mappings'] ?? []);

        return redirect()->route('staff.imports.show', $import)->with('status', __('The import was applied.'));
    }

    public function report(Import $import, ImportService $imports): Response
    {
        return response($imports->errorReport($import), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="import-'.$import->id.'-errors.csv"',
        ]);
    }
}
