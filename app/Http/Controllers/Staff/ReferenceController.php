<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\Audit;
use App\Services\CatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Categories, manufacturers and agents: reusable reference records. */
class ReferenceController extends Controller
{
    public function index(Request $request, string $type): View
    {
        $model = CatalogService::REFERENCE_MODELS[$type] ?? abort(404);
        $records = $model::query()->withCount('products')
            ->when($request->query('q'), fn ($q, $v) => $q->where('name', 'ilike', '%'.str_replace(['%', '_'], ['\%', '\_'], $v).'%'))
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('staff.references.index', ['type' => $type, 'records' => $records]);
    }

    public function store(Request $request, string $type, CatalogService $catalog): RedirectResponse
    {
        $model = CatalogService::REFERENCE_MODELS[$type] ?? abort(404);
        $data = $request->validate(['name' => ['required', 'string', 'max:150']]);
        $record = $catalog->saveReference($model, null, $data['name'], true);
        Audit::log('reference.created', $record, null, ['type' => $type, 'name' => $record->name]);

        return redirect()->route('staff.references.index', $type)->with('status', __('Saved.'));
    }

    public function update(Request $request, string $type, int $id, CatalogService $catalog): RedirectResponse
    {
        $model = CatalogService::REFERENCE_MODELS[$type] ?? abort(404);
        $record = $model::findOrFail($id);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'is_active' => ['nullable', 'boolean']]);
        $before = $record->only(['name', 'is_active']);
        $catalog->saveReference($model, $record, $data['name'], $request->boolean('is_active'));
        Audit::log('reference.updated', $record, $before, $record->only(['name', 'is_active']));

        return redirect()->route('staff.references.index', $type)->with('status', __('Saved.'));
    }
}
