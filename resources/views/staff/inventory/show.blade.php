<x-layouts.staff :title="__('Batch :n', ['n' => $batch->batch_number])">
    <x-page-header :title="$batch->product->name" :subtitle="__('Batch :n', ['n' => $batch->batch_number])" :back="route('staff.inventory.index')" :back-label="__('Stock batches')">
        @if ($batch->quarantined_at)<x-badge tone="rose">{{ __('Quarantined') }}</x-badge>@elseif ($batch->isExpired())<x-badge tone="rose">{{ __('Expired') }}</x-badge>@else<x-badge tone="emerald">{{ __('Saleable') }}</x-badge>@endif
    </x-page-header>
    <dl class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('On hand') }}</dt><dd class="text-lg font-bold tnum" data-testid="on-hand">{{ $batch->quantity_on_hand }}</dd></div>
        <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('Reserved') }}</dt><dd class="text-lg font-bold tnum" data-testid="reserved">{{ $batch->quantity_reserved }}</dd></div>
        <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('Available') }}</dt><dd class="text-lg font-bold text-emerald-800 tnum">{{ $batch->availableQuantity() }}</dd></div>
        <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('Expiry date') }}</dt><dd class="text-lg font-bold"><x-ltr>{{ $batch->expiry_date->toDateString() }}</x-ltr></dd></div>
        <div class="card p-4"><dt class="text-sm text-slate-600">{{ __('Barcode') }}</dt><dd class="text-base font-bold"><x-ltr>{{ $batch->product->barcode }}</x-ltr></dd></div>
    </dl>
    @if ($batch->quarantine_reason)<p class="alert alert-warn mb-5">{{ __('Quarantine reason') }}: {{ $batch->quarantine_reason }}</p>@endif
    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section aria-labelledby="moves-heading">
                <h2 id="moves-heading" class="card-title mb-2">{{ __('Movement history') }}</h2>
                <x-movement-table :movements="$movements" :show-product="false" />
                <div class="mt-4">{{ $movements->links() }}</div>
            </section>
            <section aria-labelledby="trace-heading">
                <h2 id="trace-heading" class="card-title mb-2">{{ __('Where this batch went') }}</h2>
                @if ($trace->isEmpty())
                    <x-empty :title="__('Not allocated to any order yet')" />
                @else
                    <div class="table-wrap" role="region" aria-label="{{ __('Batch trace') }}" tabindex="0">
                        <table class="table">
                            <thead><tr><th scope="col">{{ __('Order') }}</th><th scope="col">{{ __('Pharmacy') }}</th><th scope="col">{{ __('Phone number') }}</th><th scope="col">{{ __('State') }}</th><th scope="col" class="num">{{ __('Quantity') }}</th><th scope="col" class="num">{{ __('Returned') }}</th></tr></thead>
                            <tbody>@foreach ($trace as $row)<tr><td>@can('orders.view')<a class="link" href="{{ route('staff.orders.show', $row->order_id) }}"><x-ltr>{{ $row->order->reference }}</x-ltr></a>@else<x-ltr>{{ $row->order->reference }}</x-ltr>@endcan</td><td>{{ $row->order->pharmacy->name }}</td><td><x-ltr>{{ $row->order->pharmacy->phone }}</x-ltr></td><td>{{ $row->status === 'dispatched' ? __('Dispatched') : __('Reserved') }}@if ($row->order->dispatched_at) · <x-ltr>{{ $row->order->dispatched_at->toDateString() }}</x-ltr>@endif</td><td class="num"><x-ltr>{{ $row->quantity }}</x-ltr></td><td class="num"><x-ltr>{{ $row->returned_quantity }}</x-ltr></td></tr>@endforeach</tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
        <aside class="space-y-5">
            <form method="POST" action="{{ route('staff.inventory.update', $batch) }}" class="card card-body space-y-3" data-confirm="{{ __('Save this stock count? It changes the on-hand quantity.') }}" data-confirm-tone="primary" novalidate>
                @csrf @method('PUT')<input type="hidden" name="action" value="adjust">
                <h2 class="card-title">{{ __('Stock count / adjustment') }}</h2>
                <x-field name="quantity" type="number" :label="__('Counted quantity')" :value="$batch->quantity_on_hand" required min="0" ltr inputmode="numeric" :hint="__('Cannot be lower than the reserved quantity.')" />
                <x-field name="reason" :label="__('Reason')" required id="adjust-reason" :placeholder="__('Stock count, damage, correction…')" />
                <button class="btn btn-navy">{{ __('Save count') }}</button>
            </form>
            <form method="POST" action="{{ route('staff.inventory.update', $batch) }}" class="card card-body space-y-3" data-confirm="{{ $batch->quarantined_at ? __('Release this batch back to saleable stock?') : __('Quarantine this batch? It stops being sold immediately.') }}" novalidate>
                @csrf @method('PUT')<input type="hidden" name="action" value="{{ $batch->quarantined_at ? 'release' : 'quarantine' }}">
                <h2 class="card-title">{{ $batch->quarantined_at ? __('Release from quarantine') : __('Quarantine') }}</h2>
                <x-field name="reason" :label="__('Reason')" required id="q-reason" />
                <button class="btn {{ $batch->quarantined_at ? 'btn-secondary' : 'btn-danger' }}">{{ $batch->quarantined_at ? __('Release batch') : __('Quarantine batch') }}</button>
            </form>
            <form method="POST" action="{{ route('staff.inventory.update', $batch) }}" class="card card-body space-y-3" novalidate>
                @csrf @method('PUT')<input type="hidden" name="action" value="location">
                <x-field name="location" :label="__('Storage location')" :value="$batch->location" id="loc" />
                <button class="btn btn-secondary">{{ __('Save location') }}</button>
            </form>
        </aside>
    </div>
</x-layouts.staff>
