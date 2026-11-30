@php
    $tabs = ['all' => __('All batches'), 'low' => __('Low stock'), 'expiring' => __('Approaching expiry'), 'expired' => __('Expired'), 'quarantined' => __('Quarantined')];
    $today = now(config('sendian.timezone'))->toDateString();
@endphp
<x-layouts.staff :title="__('Stock batches')">
    <x-page-header :title="__('Stock batches')" :subtitle="__('On hand = physically in the warehouse. Reserved = held for placed orders. Available = saleable now.')">
        <a href="{{ route('staff.inventory.movements') }}" class="btn btn-secondary">{{ __('Stock movements') }}</a>
        <a href="{{ route('staff.inventory.create') }}" class="btn btn-primary">{{ __('Receive stock') }}</a>
    </x-page-header>
    <nav class="mb-4 flex flex-wrap gap-1" aria-label="{{ __('Stock views') }}">
        @foreach ($tabs as $key => $label)<a class="tab" href="{{ route('staff.inventory.index', ['view' => $key]) }}" @if ($view === $key) aria-current="page" @endif>{{ $label }}</a>@endforeach
    </nav>
    @if ($view === 'low')
        <p class="mb-3 text-sm text-slate-600">{{ __('Published products with :n or fewer saleable units.', ['n' => config('sendian.inventory.low_stock_threshold')]) }}</p>
        @if ($products->isEmpty())
            <x-empty :title="__('No low-stock products')" />
        @else
            <div class="table-wrap" role="region" aria-label="{{ __('Low stock') }}" tabindex="0">
                <table class="table">
                    <thead><tr><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Barcode') }}</th><th scope="col" class="num">{{ __('Available') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                    <tbody>@foreach ($products as $product)<tr><th scope="row" class="px-3 py-2.5 text-start font-semibold">{{ $product->name }}<span class="block text-xs font-normal text-slate-600">{{ $product->manufacturer->name }}</span></th><td><x-ltr>{{ $product->barcode }}</x-ltr></td><td class="num font-semibold text-orange-800"><x-ltr>{{ (int) $product->available_quantity }}</x-ltr></td><td><a class="btn btn-sm btn-secondary" href="{{ route('staff.inventory.create', ['product' => $product->id]) }}">{{ __('Receive stock') }}</a></td></tr>@endforeach</tbody>
                </table>
            </div>
            <div class="mt-4">{{ $products->links() }}</div>
        @endif
    @else
        <form method="GET" class="mb-4 flex flex-wrap items-end gap-2" role="search">
            <input type="hidden" name="view" value="{{ $view }}">
            <div class="min-w-48 flex-1"><label for="q" class="field-label">{{ __('Search product, barcode or batch') }}</label><input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="input"></div>
            <button class="btn btn-secondary">{{ __('Search') }}</button>
        </form>
        @if ($view === 'expiring')<p class="mb-3 text-sm text-slate-600">{{ __('Batches with stock that expire within :n days.', ['n' => config('sendian.inventory.expiry_warning_days')]) }}</p>@endif
        @if ($batches->isEmpty())
            <x-empty :title="__('No batches in this view')" />
        @else
            <div class="table-wrap" role="region" aria-label="{{ __('Stock batches') }}" tabindex="0">
                <table class="table">
                    <thead><tr><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Batch number') }}</th><th scope="col">{{ __('Expiry date') }}</th><th scope="col">{{ __('Location') }}</th><th scope="col" class="num">{{ __('On hand') }}</th><th scope="col" class="num">{{ __('Reserved') }}</th><th scope="col" class="num">{{ __('Available') }}</th><th scope="col">{{ __('State') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                    <tbody>
                        @foreach ($batches as $batch)
                            <tr>
                                <th scope="row" class="px-3 py-2.5 text-start font-semibold">{{ $batch->product->name }}<span class="block text-xs font-normal text-slate-600"><x-ltr>{{ $batch->product->barcode }}</x-ltr></span></th>
                                <td><x-ltr>{{ $batch->batch_number }}</x-ltr></td>
                                <td><x-ltr>{{ $batch->expiry_date->toDateString() }}</x-ltr></td>
                                <td>{{ $batch->location ?? '—' }}</td>
                                <td class="num"><x-ltr>{{ $batch->quantity_on_hand }}</x-ltr></td>
                                <td class="num"><x-ltr>{{ $batch->quantity_reserved }}</x-ltr></td>
                                <td class="num font-semibold"><x-ltr>{{ $batch->availableQuantity() }}</x-ltr></td>
                                <td>@if ($batch->quarantined_at)<x-badge tone="rose">{{ __('Quarantined') }}</x-badge>@elseif ($batch->isExpired())<x-badge tone="rose">{{ __('Expired') }}</x-badge>@else<x-badge tone="emerald">{{ __('Saleable') }}</x-badge>@endif</td>
                                <td><a class="btn btn-sm btn-secondary" href="{{ route('staff.inventory.show', $batch) }}">{{ __('Open') }}<span class="sr-only"> {{ $batch->batch_number }}</span></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $batches->links() }}</div>
        @endif
    @endif
</x-layouts.staff>
