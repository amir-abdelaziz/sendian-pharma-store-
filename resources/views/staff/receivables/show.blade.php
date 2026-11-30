@php
    use App\Support\Money;
    $canManage = auth()->user()->hasPermission('payments.manage');
    $sources = collect();
    foreach ($payments as $p) { $sources->put('payment:'.$p->id, __('Payment :ref — unapplied :amount', ['ref' => $p->reference, 'amount' => Money::format($p->unappliedMinor())])); }
    foreach ($credits as $c) { $sources->put('credit:'.$c->id, __('Credit note :ref — unapplied :amount', ['ref' => $c->number, 'amount' => Money::format($c->unappliedMinor())])); }
    $openInvoices = $invoices->filter(fn ($i) => $i->total_minor - (int) $i->settled_minor > 0);
@endphp
<x-layouts.staff :title="__('Statement — :name', ['name' => $pharmacy->name])">
    <x-page-header :title="__('Account statement')" :subtitle="$pharmacy->name" :back="route('staff.receivables.index')" :back-label="__('Receivables')">
        <button type="button" class="btn btn-secondary" onclick="window.print()">{{ __('Print / save as PDF') }}</button>
        @can('exports.finance')<a class="btn btn-secondary" href="{{ route('staff.exports.download', ['report' => 'statement', 'format' => 'xlsx', 'pharmacy_id' => $pharmacy->id] + array_filter($filters)) }}">{{ __('Export XLSX') }}</a>@endcan
    </x-page-header>
    <div class="mb-5"><x-balance-cards :balances="$balances" /></div>
    <x-date-filter :from="$filters['from'] ?? null" :to="$filters['to'] ?? null" />
    <x-statement-table :lines="$lines" />

    <h2 class="card-title mt-8 mb-2">{{ __('Invoices') }}</h2>
    @if ($invoices->isEmpty())
        <x-empty :title="__('No invoices yet')" />
    @else
        <div class="table-wrap" role="region" aria-label="{{ __('Invoices') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">{{ __('Invoice') }}</th><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Order') }}</th><th scope="col" class="num">{{ __('Total') }}</th><th scope="col" class="num">{{ __('Settled') }}</th><th scope="col" class="num">{{ __('Outstanding') }}</th></tr></thead>
                <tbody>@foreach ($invoices as $i)<tr><th scope="row" class="px-3 py-2.5 text-start font-semibold"><a class="link" href="{{ route('staff.invoices.show', $i) }}"><x-ltr>{{ $i->number }}</x-ltr></a></th><td><x-ltr>{{ $i->issued_on->toDateString() }}</x-ltr></td><td><a class="link" href="{{ route('staff.orders.show', $i->order_id) }}"><x-ltr>{{ $i->order->reference }}</x-ltr></a></td><td class="num"><x-money :minor="$i->total_minor" /></td><td class="num"><x-money :minor="(int) $i->settled_minor" /></td><td class="num font-semibold"><x-money :minor="$i->total_minor - (int) $i->settled_minor" /></td></tr>@endforeach</tbody>
            </table>
        </div>
    @endif

    @if ($canManage)
        <div class="no-print mt-8 grid gap-5 lg:grid-cols-2">
            <form method="POST" action="{{ $openInvoices->first() ? route('staff.invoices.allocations.store', $openInvoices->first()) : '#' }}" class="card card-body space-y-3" novalidate x-data="{ invoice: '{{ $openInvoices->first()?->id }}' }" :action="'{{ url('staff/invoices') }}/' + invoice + '/allocations'">
                @csrf
                <h2 class="card-title">{{ __('Apply unapplied money to an invoice') }}</h2>
                @if ($sources->isEmpty() || $openInvoices->isEmpty())
                    <p class="text-sm text-slate-600">{{ __('There is nothing to apply: either no unapplied payment or credit, or no invoice with an outstanding balance.') }}</p>
                @else
                    <div><label for="alloc-invoice" class="field-label">{{ __('Invoice') }}</label><select id="alloc-invoice" class="input" x-model="invoice">@foreach ($openInvoices as $i)<option value="{{ $i->id }}">{{ $i->number }} — {{ __('outstanding') }} {{ Money::format($i->total_minor - (int) $i->settled_minor) }}</option>@endforeach</select></div>
                    <x-field name="source" as="select" :label="__('Payment or credit')" required :options="$sources" id="alloc-source" />
                    <x-field name="amount" :label="__('Amount')" required ltr inputmode="decimal" id="alloc-amount" />
                    <button class="btn btn-navy">{{ __('Apply to invoice') }}</button>
                @endif
            </form>
            <form method="POST" action="{{ route('staff.refunds.store') }}" class="card card-body space-y-3" data-confirm="{{ __('Record this refund? It is a separate posted event and cannot be edited.') }}" data-confirm-tone="primary" novalidate>
                @csrf<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) Str::uuid()) }}">
                <h2 class="card-title">{{ __('Record a refund') }}</h2>
                @if ($sources->isEmpty())
                    <p class="text-sm text-slate-600">{{ __('A refund can only be paid out of an unapplied payment or credit. There is none for this pharmacy.') }}</p>
                @else
                    <x-field name="source" as="select" :label="__('Refund out of')" required :options="$sources" id="refund-source" />
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="amount" :label="__('Refund amount')" required ltr inputmode="decimal" id="refund-amount" />
                        <x-field name="method" as="select" :label="__('Refund method')" required :options="['bank_transfer' => __('Bank transfer'), 'cash' => __('Cash')]" id="refund-method" />
                        <x-field name="reference" :label="__('Refund reference')" required ltr id="refund-reference" />
                        <x-field name="refunded_on" type="date" :label="__('Refund date')" required :value="now(config('sendian.timezone'))->toDateString()" id="refund-date" />
                    </div>
                    <x-field name="note" :label="__('Note')" id="refund-note" />
                    <button class="btn btn-navy">{{ __('Record refund') }}</button>
                @endif
            </form>
        </div>
    @endif
</x-layouts.staff>
