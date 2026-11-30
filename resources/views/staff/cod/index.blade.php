@php($canManage = auth()->user()->hasPermission('payments.manage'))
<x-layouts.staff :title="__('Cash collection')">
    <x-page-header :title="__('Cash collection')" :subtitle="__('Cash-on-delivery orders that were dispatched. Delivery and cash collection are recorded separately: an order is paid only when the full amount is recorded here.')" />
    <nav class="mb-4 flex gap-1" aria-label="{{ __('Filter') }}">
        <a class="tab" href="{{ route('staff.cod.index') }}" @if (request('show') !== 'all') aria-current="page" @endif>{{ __('Awaiting collection') }}</a>
        <a class="tab" href="{{ route('staff.cod.index', ['show' => 'all']) }}" @if (request('show') === 'all') aria-current="page" @endif>{{ __('All dispatched COD orders') }}</a>
    </nav>
    @if ($orders->isEmpty())
        <x-empty :title="__('No cash waiting to be collected')" />
    @else
        <ul class="space-y-3">
            @foreach ($orders as $order)
                <li class="card card-body">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="text-sm">
                            <p class="text-base font-bold"><a class="link" href="{{ route('staff.orders.show', $order) }}"><x-ltr>{{ $order->reference }}</x-ltr></a> <x-status :value="$order->fulfillment_status" /> <x-status :value="$order->payment_status" /></p>
                            <p class="mt-1 text-slate-700">{{ $order->pharmacy->name }} · <x-ltr>{{ $order->pharmacy->phone }}</x-ltr></p>
                            <p class="text-slate-600">{{ __('Dispatched') }}: {{ $order->dispatched_at?->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }} @if ($order->delivered_at)· {{ __('Delivered') }}: {{ $order->delivered_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}@endif</p>
                        </div>
                        <dl class="text-end text-sm"><dt class="text-slate-600">{{ __('Balance to collect') }}</dt><dd class="text-lg font-bold text-rose-800"><x-money :minor="$order->balanceMinor()" :currency="$order->currency" /></dd><dd class="text-slate-600">{{ __('Total') }}: <x-money :minor="$order->total_minor" :currency="$order->currency" /></dd></dl>
                    </div>
                    @if ($canManage && $order->balanceMinor() > 0)
                        <details class="mt-3 rounded-lg border border-line p-3" @if (old('order_id') == $order->id) open @endif>
                            <summary class="cursor-pointer font-semibold text-navy-900">{{ __('Record cash collected') }}<span class="sr-only"> — {{ $order->reference }}</span></summary>
                            <form method="POST" action="{{ route('staff.cod.collect', $order) }}" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-confirm="{{ __('Record this cash collection for order :ref?', ['ref' => $order->reference]) }}" data-confirm-tone="primary" novalidate>
                                @csrf
                                <input type="hidden" name="idempotency_key" value="{{ old('order_id') == $order->id ? old('idempotency_key') : (string) Str::uuid() }}"><input type="hidden" name="order_id" value="{{ $order->id }}">
                                @php($mine = old('order_id') == $order->id)
                                <x-field name="amount" :label="__('Amount collected')" required ltr inputmode="decimal" id="amount-{{ $order->id }}" :value="$mine ? old('amount') : \App\Support\Money::toDecimal($order->balanceMinor())" :bag="$mine ? 'default' : 'none'" :fresh="! $mine" />
                                <x-field name="reference" :label="__('Collection reference')" required ltr id="ref-{{ $order->id }}" :value="$mine ? old('reference') : ''" :hint="__('Receipt book or handover number.')" :bag="$mine ? 'default' : 'none'" :fresh="! $mine" />
                                <x-field name="collected_on" type="date" :label="__('Collection date')" required id="date-{{ $order->id }}" :value="$mine ? old('collected_on') : now(config('sendian.timezone'))->toDateString()" :bag="$mine ? 'default' : 'none'" :fresh="! $mine" />
                                <x-field name="collected_by" :label="__('Collected by')" required id="by-{{ $order->id }}" :value="$mine ? old('collected_by') : ''" :bag="$mine ? 'default' : 'none'" :fresh="! $mine" />
                                <div class="sm:col-span-2 lg:col-span-4"><button class="btn btn-primary">{{ __('Record collection') }}</button></div>
                            </form>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.staff>
