@php
    $s = $import->summary ?? [];
    $errors_ = $import->errors ?? [];
    $labels = ['manufacturers' => __('Manufacturers'), 'agents' => __('Agents'), 'categories' => __('Categories')];
    $fieldLabels = ['name' => __('Product name'), 'unit' => __('Sale unit'), 'manufacturer' => __('Manufacturer'), 'agent' => __('Agent'), 'category' => __('Category'), 'original_price' => __('Original price'), 'sale_price' => __('Selling price'), 'is_active' => __('Published')];
@endphp
<x-layouts.staff :title="__('Import preview')">
    <x-page-header :title="$import->status === 'previewed' ? __('Import preview') : __('Import result')" :subtitle="$import->original_name" :back="route('staff.imports.index')" :back-label="__('All imports')" />
    @if ($import->status === 'applied')
        <div class="alert alert-success mb-4" role="status"><p>{{ __('This import was applied on :date.', ['date' => $import->applied_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i')]) }}
            @if (isset($s['applied']['created'])) {{ __(':created created, :updated updated.', $s['applied']) }} @elseif (isset($s['applied']['batches'])) {{ __(':batches batches, :units units received.', $s['applied']) }} @endif</p></div>
    @elseif ($import->status !== 'previewed')
        <div class="alert alert-error mb-4" role="alert"><p>{{ $import->failure_message ?? __('This import was not applied.') }} {{ __('The catalog and stock were not changed.') }}</p></div>
    @endif

    <dl class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('Rows read') }}</dt><dd class="text-lg font-bold tnum">{{ $s['total_rows'] ?? 0 }}</dd></div>
        @if ($import->kind === 'products')
            <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('To create') }}</dt><dd class="text-lg font-bold text-emerald-800 tnum" data-testid="import-creates">{{ $s['creates'] ?? 0 }}</dd></div>
            <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('To update') }}</dt><dd class="text-lg font-bold text-sky-800 tnum" data-testid="import-updates">{{ $s['updates'] ?? 0 }}</dd></div>
            <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('Unchanged') }}</dt><dd class="text-lg font-bold tnum">{{ $s['unchanged'] ?? 0 }}</dd></div>
        @else
            <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('Batches') }}</dt><dd class="text-lg font-bold text-emerald-800 tnum">{{ $s['batches'] ?? 0 }}</dd></div>
            <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('Units') }}</dt><dd class="text-lg font-bold tnum">{{ $s['units'] ?? 0 }}</dd></div>
        @endif
        <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('Rows with errors') }}</dt><dd class="text-lg font-bold {{ ($s['error_rows'] ?? 0) > 0 ? 'text-rose-800' : '' }} tnum" data-testid="import-error-rows">{{ $s['error_rows'] ?? 0 }}</dd></div>
    </dl>

    @if ($errors_ !== [])
        <section class="mb-6" aria-labelledby="errors-heading">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 id="errors-heading" class="card-title">{{ __('Errors to fix in the file') }}</h2>
                <a class="btn btn-sm btn-secondary" href="{{ route('staff.imports.report', $import) }}">{{ __('Download error report (CSV)') }}</a>
            </div>
            <p class="mb-2 text-sm text-slate-700">{{ __('Nothing can be imported while the file has errors. Correct the rows below in Excel and upload the file again.') }}</p>
            <div class="table-wrap" role="region" aria-label="{{ __('Import errors') }}" tabindex="0">
                <table class="table">
                    <thead><tr><th scope="col">{{ __('Row') }}</th><th scope="col">{{ __('Column') }}</th><th scope="col">{{ __('Problem') }}</th></tr></thead>
                    <tbody>@foreach (array_slice($errors_, 0, 300) as $e)<tr><td><x-ltr>{{ $e['row'] }}</x-ltr></td><td><x-ltr>{{ $e['column'] }}</x-ltr></td><td>{{ $e['message'] }}</td></tr>@endforeach</tbody>
                </table>
            </div>
            @if (count($errors_) > 300)<p class="mt-2 text-sm text-slate-600">{{ __('Showing the first 300 of :n errors. The CSV report has all of them.', ['n' => count($errors_)]) }}</p>@endif
        </section>
    @endif

    <form method="POST" action="{{ route('staff.imports.confirm', $import) }}" data-confirm="{{ __('Apply this import now? This writes to the live catalog.') }}" data-confirm-tone="primary" data-confirm-label="{{ __('Apply import') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $import->token }}">
        @if ($import->kind === 'products')
            @foreach ($labels as $type => $label)
                @if (! empty($s['new_references'][$type]))
                    <section class="card card-body mb-5" aria-labelledby="ref-{{ $type }}">
                        <h2 id="ref-{{ $type }}" class="card-title">{{ __('New :type found in the file', ['type' => $label]) }}</h2>
                        <p class="mt-1 mb-3 text-sm text-slate-600">{{ __('Confirm that each one should be created, or map it to an existing record (for example to fix a spelling difference).') }}</p>
                        <ul class="space-y-3">
                            @foreach ($s['new_references'][$type] as $ref)
                                <li class="flex flex-wrap items-center gap-3">
                                    <span class="min-w-40 font-medium">{{ $ref['name'] }}</span>
                                    @if ($import->status === 'previewed' && $canConfirm)
                                        <label class="sr-only" for="map-{{ $type }}-{{ $loop->index }}">{{ __('Action for :name', ['name' => $ref['name']]) }}</label>
                                        <select id="map-{{ $type }}-{{ $loop->index }}" name="mappings[{{ $type }}][{{ $ref['key'] }}]" class="input max-w-xs">
                                            <option value="create">{{ __('Create as new') }}</option>
                                            @foreach ($existing[$type] ?? [] as $record)<option value="{{ $record->id }}">{{ __('Use existing: :name', ['name' => $record->name]) }}</option>@endforeach
                                        </select>
                                    @else
                                        <x-badge tone="sky">{{ ($import->mappings[$type][$ref['key']] ?? 'create') === 'create' ? __('Create as new') : __('Mapped to an existing record') }}</x-badge>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach
            @if (! empty($s['changes']))
                <section class="mb-6" aria-labelledby="changes-heading">
                    <h2 id="changes-heading" class="card-title mb-2">{{ __('Proposed changes to existing products') }}</h2>
                    <div class="table-wrap" role="region" aria-label="{{ __('Proposed changes') }}" tabindex="0">
                        <table class="table">
                            <thead><tr><th scope="col">{{ __('Row') }}</th><th scope="col">{{ __('Barcode') }}</th><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Field') }}</th><th scope="col">{{ __('Current') }}</th><th scope="col">{{ __('New') }}</th></tr></thead>
                            <tbody>
                                @foreach ($s['changes'] as $change)
                                    @foreach ($change['diff'] as $field => $d)
                                        <tr><td><x-ltr>{{ $change['row'] }}</x-ltr></td><td><x-ltr>{{ $change['barcode'] }}</x-ltr></td><td>{{ $change['name'] }}</td><td>{{ $fieldLabels[$field] ?? $field }}</td>
                                            <td class="text-slate-600"><bdi>{{ is_bool($d['from']) ? ($d['from'] ? __('Yes') : __('No')) : ($d['from'] ?? '—') }}</bdi></td>
                                            <td class="font-semibold"><bdi>{{ is_bool($d['to']) ? ($d['to'] ? __('Yes') : __('No')) : $d['to'] }}</bdi></td></tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        @else
            @if (! empty($import->rows))
                <section class="mb-6" aria-labelledby="rows-heading">
                    <h2 id="rows-heading" class="card-title mb-2">{{ __('Batches to receive') }}</h2>
                    <div class="table-wrap" role="region" aria-label="{{ __('Batches to receive') }}" tabindex="0">
                        <table class="table">
                            <thead><tr><th scope="col">{{ __('Row') }}</th><th scope="col">{{ __('Barcode') }}</th><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Batch number') }}</th><th scope="col">{{ __('Expiry date') }}</th><th scope="col" class="num">{{ __('Quantity') }}</th></tr></thead>
                            <tbody>@foreach (array_slice($import->rows, 0, 300) as $row)<tr><td><x-ltr>{{ $row['row'] }}</x-ltr></td><td><x-ltr>{{ $row['barcode'] }}</x-ltr></td><td>{{ $row['product_name'] }}</td><td><x-ltr>{{ $row['batch_number'] }}</x-ltr></td><td><x-ltr>{{ $row['expiry_date'] }}</x-ltr></td><td class="num"><x-ltr>{{ $row['quantity'] }}</x-ltr></td></tr>@endforeach</tbody>
                        </table>
                    </div>
                </section>
            @endif
        @endif

        @if ($import->status === 'previewed')
            @if ($canConfirm)
                <div class="flex flex-wrap items-center gap-3"><button class="btn btn-primary">{{ __('Confirm and apply import') }}</button><a href="{{ route('staff.imports.index') }}" class="btn btn-secondary">{{ __('Discard preview') }}</a></div>
            @elseif ($import->actor_id !== auth()->id())
                <p class="alert alert-info">{{ __('Only the staff member who uploaded this file can confirm it.') }}</p>
            @endif
        @endif
    </form>
</x-layouts.staff>
