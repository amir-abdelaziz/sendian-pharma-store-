@php($statusTone = ['previewed' => 'amber', 'applied' => 'emerald', 'failed' => 'rose', 'stale' => 'slate', 'rejected' => 'rose'])
@php($statusLabel = ['previewed' => __('Preview — not applied'), 'applied' => __('Applied'), 'failed' => __('Failed — nothing changed'), 'stale' => __('Out of date — nothing changed'), 'rejected' => __('Rejected — nothing changed')])
<x-layouts.staff :title="__('Excel import')">
    <x-page-header :title="__('Excel import')" :subtitle="__('Every upload is shown as a preview first. Nothing is saved until you confirm.')">
        <a href="{{ route('staff.imports.template') }}" class="btn btn-secondary">{{ __('Download XLSX template') }}</a>
    </x-page-header>
    <div class="grid gap-5 lg:grid-cols-2">
        <form method="POST" action="{{ route('staff.imports.store') }}" enctype="multipart/form-data" class="card card-body space-y-4" novalidate>
            @csrf
            <h2 class="card-title">{{ __('Products') }}</h2>
            <input type="hidden" name="kind" value="products">
            <fieldset>
                <legend class="field-label">{{ __('Mode') }}</legend>
                <label class="mb-2 flex items-start gap-2 text-sm"><input type="radio" name="mode" value="create_only" class="mt-1 size-4 accent-emerald-700" @checked(old('mode', 'create_only') === 'create_only')> <span><span class="font-medium">{{ __('Create only') }}</span><span class="block text-slate-600">{{ __('Rows whose barcode already exists are reported as errors.') }}</span></span></label>
                <label class="flex items-start gap-2 text-sm"><input type="radio" name="mode" value="upsert" class="mt-1 size-4 accent-emerald-700" @checked(old('mode') === 'upsert')> <span><span class="font-medium">{{ __('Create or update by barcode') }}</span><span class="block text-slate-600">{{ __('Existing products are updated. Blank cells keep the current value. Photos and stock are never changed.') }}</span></span></label>
            </fieldset>
            <x-field name="file" as="file" :label="__('Excel file')" required accept=".xlsx" id="products-file" :hint="__('XLSX, up to :size MB and :rows rows.', ['size' => round(config('sendian.import.max_kb') / 1024, 1), 'rows' => config('sendian.import.max_rows')])" />
            <button class="btn btn-primary">{{ __('Upload and preview') }}</button>
        </form>
        <form method="POST" action="{{ route('staff.imports.store') }}" enctype="multipart/form-data" class="card card-body space-y-4" novalidate>
            @csrf
            <h2 class="card-title">{{ __('Opening stock (batches)') }}</h2>
            <input type="hidden" name="kind" value="batches"><input type="hidden" name="mode" value="opening_stock">
            <p class="text-sm text-slate-600">{{ __('A separate, audited action: each row creates a stock batch and an inventory movement. Batches that already exist are reported as duplicates.') }}</p>
            <x-field name="file" as="file" :label="__('Excel file')" required accept=".xlsx" id="batches-file" />
            <button class="btn btn-primary">{{ __('Upload and preview') }}</button>
        </form>
    </div>
    <h2 class="card-title mt-8 mb-3">{{ __('Import history') }}</h2>
    @if ($imports->isEmpty())
        <x-empty :title="__('No imports yet')" />
    @else
        <div class="table-wrap" role="region" aria-label="{{ __('Import history') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('File') }}</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('By') }}</th><th scope="col">{{ __('Outcome') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                <tbody>
                    @foreach ($imports as $import)
                        <tr>
                            <td>{{ $import->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</td>
                            <td>{{ $import->original_name }}</td>
                            <td>{{ ['create_only' => __('Products — create only'), 'upsert' => __('Products — create or update'), 'opening_stock' => __('Opening stock')][$import->mode] }}</td>
                            <td>{{ $import->actor->name }}</td>
                            <td><x-badge :tone="$statusTone[$import->status]">{{ $statusLabel[$import->status] }}</x-badge></td>
                            <td><a class="btn btn-sm btn-secondary" href="{{ route('staff.imports.show', $import) }}">{{ __('Open') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $imports->links() }}</div>
    @endif
</x-layouts.staff>
