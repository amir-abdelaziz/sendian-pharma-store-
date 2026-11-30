@php
    $staff = auth()->user()->isStaff();
    $layout = $staff ? 'layouts.staff' : 'layouts.pharmacy';
    $credited = $invoice->creditNotes->sum('amount_minor');
@endphp
<x-dynamic-component :component="$layout" :title="__('Invoice :n', ['n' => $invoice->number])">
    <x-page-header :title="__('Sales invoice')" :back="$staff ? route('staff.orders.show', $invoice->order_id) : route('pharmacy.invoices.index')">
        <button type="button" class="btn btn-secondary" onclick="window.print()">{{ __('Print / save as PDF') }}</button>
    </x-page-header>
    <article class="card card-body mx-auto max-w-4xl" aria-label="{{ __('Invoice :n', ['n' => $invoice->number]) }}">
        <header class="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-4">
            <div>
                <x-logo />
                <p class="mt-2 text-sm text-slate-700">{{ $invoice->seller_snapshot['name'] ?? '' }}</p>
                @if (! empty($invoice->seller_snapshot['tax_registration_number']))<p class="text-sm text-slate-700">{{ __('Tax registration number') }}: <x-ltr>{{ $invoice->seller_snapshot['tax_registration_number'] }}</x-ltr></p>@endif
            </div>
            <dl class="text-sm">
                <div class="flex gap-2"><dt class="text-slate-600">{{ __('Invoice number') }}:</dt><dd class="font-bold"><x-ltr data-testid="invoice-number">{{ $invoice->number }}</x-ltr></dd></div>
                <div class="flex gap-2"><dt class="text-slate-600">{{ __('Issue date') }}:</dt><dd><x-ltr>{{ $invoice->issued_on->toDateString() }}</x-ltr></dd></div>
                <div class="flex gap-2"><dt class="text-slate-600">{{ __('Order') }}:</dt><dd><x-ltr>{{ $invoice->order->reference }}</x-ltr></dd></div>
                <div class="flex gap-2"><dt class="text-slate-600">{{ __('Currency') }}:</dt><dd><x-ltr>{{ $invoice->currency }}</x-ltr></dd></div>
            </dl>
        </header>
        <section class="py-4 text-sm">
            <h2 class="font-semibold">{{ __('Billed to') }}</h2>
            <address class="mt-1 not-italic text-slate-700">{{ $invoice->buyer_snapshot['pharmacy_name'] ?? '' }}<br>{{ $invoice->buyer_snapshot['address_line'] ?? '' }}, {{ $invoice->buyer_snapshot['city'] ?? '' }}<br><x-ltr>{{ $invoice->buyer_snapshot['phone'] ?? '' }}</x-ltr></address>
        </section>
        <div class="table-wrap shadow-none" role="region" aria-label="{{ __('Invoice lines') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">#</th><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Barcode') }}</th><th scope="col" class="num">{{ __('Unit price') }}</th><th scope="col" class="num">{{ __('Quantity') }}</th><th scope="col" class="num">{{ __('Line total') }}</th></tr></thead>
                <tbody>
                    @foreach ($invoice->lines as $i => $line)
                        <tr><td><x-ltr>{{ $i + 1 }}</x-ltr></td><td>{{ $line['name'] }} <span class="text-xs text-slate-600">({{ $line['unit'] }})</span></td><td><x-ltr>{{ $line['barcode'] }}</x-ltr></td><td class="num"><x-money :minor="$line['unit_price_minor']" :currency="$invoice->currency" /></td><td class="num"><x-ltr>{{ $line['quantity'] }}</x-ltr></td><td class="num"><x-money :minor="$line['line_total_minor']" :currency="$invoice->currency" /></td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4 ms-auto max-w-sm">
            <x-totals :subtotal="$invoice->subtotal_minor" :delivery="$invoice->delivery_fee_minor" :tax="$invoice->tax_minor" :total="$invoice->total_minor" :rate-bp="$invoice->tax_rate_bp" :tax-label="$invoice->seller_snapshot['tax_label'] ?? null" :adjustment="$invoice->adjustment_minor" />
            <dl class="mt-3 space-y-2 border-t border-line pt-3 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-slate-600">{{ __('Payments and credits applied') }}</dt><dd><x-money :minor="$settled" :currency="$invoice->currency" /></dd></div>
                <div class="flex justify-between gap-4 font-semibold"><dt>{{ __('Outstanding') }}</dt><dd><x-money :minor="max(0, $invoice->total_minor - $settled)" :currency="$invoice->currency" /></dd></div>
            </dl>
        </div>
        @if ($invoice->creditNotes->isNotEmpty())
            <section class="mt-5 border-t border-line pt-4 text-sm">
                <h2 class="font-semibold">{{ __('Credit notes') }}</h2>
                <ul class="mt-2 space-y-1">
                    @foreach ($invoice->creditNotes as $note)
                        <li><x-ltr class="font-medium">{{ $note->number }}</x-ltr> · <x-ltr>{{ $note->issued_on->toDateString() }}</x-ltr> · <x-money :minor="$note->amount_minor" :currency="$invoice->currency" /> — {{ $note->reason }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
</x-dynamic-component>
