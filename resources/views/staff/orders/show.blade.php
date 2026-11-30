@php
    use App\Enums\FulfillmentStatus as F;
    use App\Enums\PaymentMethod;
    $user = auth()->user();
    $canManage = $user->hasPermission('orders.manage');
    $canFinance = $user->hasPermission('payments.manage');
    $net = $order->paid_minor - $order->refunded_minor;
    $blockedByPayment = $order->payment_method === PaymentMethod::BankTransfer && $net < $order->total_minor;
    $next = [F::Placed->value => ['confirmed', __('Confirm order')], F::Confirmed->value => ['preparing', __('Start preparing')], F::Preparing->value => ['dispatched', __('Dispatch order')], F::Dispatched->value => ['delivered', __('Mark as delivered')]][$order->fulfillment_status->value] ?? null;
    $attention = ['allocation_quarantined' => __('A batch reserved for this order was quarantined. Dispatch will try to replace it from other stock.'), 'allocation_blocked' => __('Dispatch is blocked: a reserved batch is expired or quarantined and there is not enough other stock. Receive stock, release the batch, or cancel the order.'), 'reservation_expired_protected' => __('The reservation window has passed, but this order has a receipt under review or a partial payment, so it was not cancelled automatically. Decide whether to keep or cancel it.')];
    $dispatched = $order->items->flatMap->allocations->where('status', 'dispatched');
@endphp
<x-layouts.staff :title="__('Order :ref', ['ref' => $order->reference])">
    <x-page-header :title="__('Order')" :back="route('staff.orders.index')" :back-label="__('All orders')">
        @if ($order->invoice)<a href="{{ route('staff.invoices.show', $order->invoice) }}" class="btn btn-secondary">{{ __('View invoice') }} <x-ltr>{{ $order->invoice->number }}</x-ltr></a>@endif
    </x-page-header>
    <div class="card card-body mb-5 flex flex-wrap items-center gap-x-6 gap-y-3">
        <p class="text-lg font-bold text-navy-900"><x-ltr>{{ $order->reference }}</x-ltr></p>
        <p class="flex items-center gap-2 text-sm"><span class="text-slate-600">{{ __('Status') }}:</span> <x-status :value="$order->fulfillment_status" /></p>
        <p class="flex items-center gap-2 text-sm"><span class="text-slate-600">{{ __('Payment') }}:</span> <x-status :value="$order->payment_status" /></p>
        <p class="text-sm"><span class="text-slate-600">{{ __('Method') }}:</span> {{ $order->payment_method->label() }}</p>
        <p class="text-sm"><span class="text-slate-600">{{ __('Pharmacy') }}:</span> <a class="link" href="{{ route('staff.pharmacies.show', $order->pharmacy) }}">{{ $order->pharmacy->name }}</a> <x-status :value="$order->pharmacy->status" /></p>
    </div>
    @if ($order->needs_attention)<div class="alert alert-warn mb-5" role="alert"><p><span class="font-semibold">{{ __('Needs attention') }}:</span> {{ $attention[$order->attention_reason] ?? $order->attention_reason }}</p></div>@endif

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section aria-labelledby="items-heading">
                <h2 id="items-heading" class="card-title mb-2">{{ __('Items and allocated batches') }}</h2>
                <div class="table-wrap" role="region" aria-label="{{ __('Order items') }}" tabindex="0">
                    <table class="table">
                        <thead><tr><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Barcode') }}</th><th scope="col" class="num">{{ __('Quantity') }}</th><th scope="col">{{ __('Batches (FEFO)') }}</th><th scope="col" class="num">{{ __('Unit price') }}</th><th scope="col" class="num">{{ __('Line total') }}</th></tr></thead>
                        <tbody>
                            @foreach ($order->items as $item)
                                <tr>
                                    <th scope="row" class="px-3 py-2.5 text-start font-medium">{{ $item->product_name }}<span class="block text-xs font-normal text-slate-600">{{ $item->unit }}</span>@if ($item->returned_quantity > 0)<span class="block text-xs font-medium text-orange-800">{{ __('Returned: :n', ['n' => $item->returned_quantity]) }}</span>@endif</th>
                                    <td><x-ltr>{{ $item->barcode }}</x-ltr></td>
                                    <td class="num"><x-ltr>{{ $item->quantity }}</x-ltr></td>
                                    <td><ul class="space-y-1 text-xs">@foreach ($item->allocations->where('status', '!=', 'released') as $a)<li><x-ltr class="font-semibold">{{ $a->batch->batch_number }}</x-ltr> × <x-ltr>{{ $a->quantity }}</x-ltr> · {{ __('exp.') }} <x-ltr>{{ $a->batch->expiry_date->toDateString() }}</x-ltr>@if (! $a->batch->isSaleable() && $a->status === 'reserved') <x-badge tone="rose">{{ __('Not saleable') }}</x-badge>@endif</li>@endforeach</ul></td>
                                    <td class="num"><x-money :minor="$item->unit_price_minor" :currency="$order->currency" /></td>
                                    <td class="num"><x-money :minor="$item->line_total_minor" :currency="$order->currency" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($order->customer_note)<p class="mt-3 rounded-lg bg-navy-50 p-3 text-sm"><span class="font-semibold">{{ __('Note from the pharmacy') }}:</span> {{ $order->customer_note }}</p>@endif
            </section>

            <section aria-labelledby="payments-heading">
                <h2 id="payments-heading" class="card-title mb-2">{{ __('Payments') }}</h2>
                @if ($order->payments->isEmpty() && $order->transferSubmissions->isEmpty())
                    <p class="card card-body text-sm text-slate-600">{{ __('No payments recorded for this order.') }}</p>
                @else
                    <ul class="card divide-y divide-line text-sm">
                        @foreach ($order->transferSubmissions as $s)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"><span>{{ __('Transfer submitted') }} · <x-ltr>{{ $s->reference }}</x-ltr></span><span class="flex items-center gap-2"><x-badge :tone="['submitted' => 'amber', 'accepted' => 'emerald', 'rejected' => 'rose'][$s->status]">{{ ['submitted' => __('Under review'), 'accepted' => __('Accepted'), 'rejected' => __('Rejected')][$s->status] }}</x-badge>@can('payments.view')<a class="btn btn-sm btn-secondary" href="{{ route('staff.transfers.show', $s) }}">{{ __('Open') }}</a>@endcan</span></li>
                        @endforeach
                        @foreach ($order->payments as $p)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                                <span>{{ $p->method === 'cash' ? __('Cash collected') : __('Bank transfer') }} · <x-ltr>{{ $p->reference }}</x-ltr> · <x-ltr>{{ $p->received_on->toDateString() }}</x-ltr> · {{ $p->recorder->name }}</span>
                                <span class="flex items-center gap-2"><span class="font-semibold"><x-money :minor="$p->amount_minor" :currency="$p->currency" /></span>@if ($p->status === 'reversed')<x-badge tone="rose">{{ __('Reversed') }}</x-badge>@endif</span>
                                @if ($canFinance && $p->status === 'posted')
                                    <details class="w-full text-sm">
                                        <summary class="cursor-pointer font-medium text-rose-800">{{ __('Reverse this payment') }}<span class="sr-only"> <x-ltr>{{ $p->reference }}</x-ltr></span></summary>
                                        <form method="POST" action="{{ route('staff.payments.reverse', $p) }}" class="mt-2 flex flex-wrap items-end gap-2" data-confirm="{{ __('Reverse payment :ref? The payment stays on record as reversed and its allocations are undone.', ['ref' => $p->reference]) }}" data-confirm-label="{{ __('Reverse payment') }}" novalidate>
                                            @csrf
                                            <div class="min-w-48 flex-1"><label class="field-label" for="reverse-{{ $p->id }}">{{ __('Reason') }}</label><input id="reverse-{{ $p->id }}" name="reason" class="input" required maxlength="500"></div>
                                            <button class="btn btn-danger-outline">{{ __('Reverse payment') }}</button>
                                        </form>
                                    </details>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($order->returns->isNotEmpty())
                <section aria-labelledby="returns-heading">
                    <h2 id="returns-heading" class="card-title mb-2">{{ __('Returns') }}</h2>
                    <ul class="space-y-2">
                        @foreach ($order->returns as $return)
                            <li class="card card-body text-sm">
                                <p class="font-medium">{{ $return->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }} · {{ $return->inspector->name }} @if ($return->creditNote)· <x-badge tone="emerald">{{ __('Credited') }} <x-ltr>{{ $return->creditNote->number }}</x-ltr></x-badge>@else · <x-badge tone="amber">{{ __('Awaiting credit decision') }}</x-badge>@endif</p>
                                <ul class="mt-1 list-disc ps-5">@foreach ($return->items as $ri)<li>{{ $ri->orderItem->product_name }} × <x-ltr>{{ $ri->quantity }}</x-ltr> — {{ ['restock' => __('Back to saleable stock'), 'quarantine' => __('Quarantined'), 'discard' => __('Discarded')][$ri->disposition] }}</li>@endforeach</ul>
                                @if ($return->note)<p class="mt-1 text-slate-700">{{ $return->note }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($canManage && $dispatched->isNotEmpty() && $dispatched->sum(fn ($a) => $a->quantity - $a->returned_quantity) > 0)
                <section class="card card-body" aria-labelledby="return-heading">
                    <h2 id="return-heading" class="card-title">{{ __('Record an inspected return') }}</h2>
                    <p class="mt-1 mb-3 text-sm text-slate-600">{{ __('Inspect the goods first. Choose for each line whether the units go back to saleable stock, into quarantine, or are discarded. Finance then decides the credit.') }}</p>
                    <form method="POST" action="{{ route('staff.orders.returns.store', $order) }}" data-confirm="{{ __('Record this return? Stock is updated immediately.') }}" data-confirm-tone="primary" novalidate>
                        @csrf
                        <div class="table-wrap shadow-none" role="region" aria-label="{{ __('Return lines') }}" tabindex="0">
                            <table class="table">
                                <thead><tr><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Batch number') }}</th><th scope="col" class="num">{{ __('Can return') }}</th><th scope="col">{{ __('Returned quantity') }}</th><th scope="col">{{ __('Decision') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($dispatched as $i => $a)
                                        @continue($a->quantity - $a->returned_quantity <= 0)
                                        @php($item = $order->items->firstWhere('id', $a->order_item_id))
                                        <tr>
                                            <td>{{ $item->product_name }}<input type="hidden" name="lines[{{ $i }}][allocation_id]" value="{{ $a->id }}"></td>
                                            <td><x-ltr>{{ $a->batch->batch_number }}</x-ltr></td>
                                            <td class="num"><x-ltr>{{ $a->quantity - $a->returned_quantity }}</x-ltr></td>
                                            <td><label class="sr-only" for="rq-{{ $a->id }}">{{ __('Returned quantity of :product', ['product' => $item->product_name]) }}</label><input id="rq-{{ $a->id }}" type="number" name="lines[{{ $i }}][quantity]" value="{{ old("lines.$i.quantity", 0) }}" min="0" max="{{ $a->quantity - $a->returned_quantity }}" class="input w-24" dir="ltr" inputmode="numeric"></td>
                                            <td><label class="sr-only" for="rd-{{ $a->id }}">{{ __('Decision for :product', ['product' => $item->product_name]) }}</label><select id="rd-{{ $a->id }}" name="lines[{{ $i }}][disposition]" class="input"><option value="quarantine">{{ __('Quarantine') }}</option><option value="restock">{{ __('Back to saleable stock') }}</option><option value="discard">{{ __('Discard') }}</option></select></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @error('lines')<p class="field-error">{{ $message }}</p>@enderror
                        <div class="mt-3"><x-field name="note" :label="__('Inspection note')" id="return-note" /></div>
                        <button class="btn btn-navy mt-3">{{ __('Record return') }}</button>
                    </form>
                </section>
            @endif

            @if ($canFinance && $order->invoice)
                <section class="card card-body" aria-labelledby="credit-heading">
                    <h2 id="credit-heading" class="card-title">{{ __('Issue a credit note') }}</h2>
                    <p class="mt-1 mb-3 text-sm text-slate-600">{{ __('For an approved return or a correction. The credit reduces what is outstanding on the invoice; anything left over becomes unapplied credit that can be refunded separately.') }}</p>
                    <form method="POST" action="{{ route('staff.invoices.credit-notes.store', $order->invoice) }}" class="grid gap-3 sm:grid-cols-2" data-confirm="{{ __('Issue this credit note? Posted documents cannot be edited.') }}" data-confirm-tone="primary" novalidate>
                        @csrf
                        <x-field name="amount" :label="__('Credit amount')" required ltr inputmode="decimal" id="credit-amount" :hint="__('Not yet credited on this invoice: :amount', ['amount' => \App\Support\Money::format($order->invoice->total_minor - $order->invoice->creditNotes->sum('amount_minor'))])" />
                        @php($open = $order->returns->filter(fn ($r) => ! $r->creditNote))
                        @if ($open->isNotEmpty())
                            <x-field name="order_return_id" as="select" :label="__('Linked return')" placeholder="—" :options="$open->mapWithKeys(fn ($r) => [$r->id => $r->created_at->format('Y-m-d H:i')])" id="credit-return" />
                        @endif
                        <x-field name="reason" :label="__('Reason')" required class="sm:col-span-2" id="credit-reason" />
                        <div class="sm:col-span-2"><button class="btn btn-navy">{{ __('Issue credit note') }}</button></div>
                    </form>
                </section>
            @endif
        </div>

        <aside class="space-y-5">
            <section class="card card-body" aria-label="{{ __('Totals') }}">
                <x-totals :subtotal="$order->subtotal_minor" :delivery="$order->delivery_fee_minor" :tax="$order->tax_minor" :total="$order->total_minor" :rate-bp="$order->tax_rate_bp" :tax-label="$order->tax_label" :adjustment="$order->adjustment_minor" />
                <dl class="mt-3 space-y-2 border-t border-line pt-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-600">{{ __('Paid (verified)') }}</dt><dd data-testid="paid"><x-money :minor="$order->paid_minor" :currency="$order->currency" /></dd></div>
                    @if ($order->refunded_minor > 0)<div class="flex justify-between gap-4"><dt class="text-slate-600">{{ __('Refunded') }}</dt><dd><x-money :minor="$order->refunded_minor" :currency="$order->currency" /></dd></div>@endif
                    <div class="flex justify-between gap-4 font-semibold"><dt>{{ __('Balance') }}</dt><dd><x-money :minor="$order->balanceMinor()" :currency="$order->currency" /></dd></div>
                </dl>
            </section>

            @if ($canManage && ! $order->isCancelled() && $order->fulfillment_status !== F::Delivered)
                <section class="card card-body" aria-labelledby="actions-heading">
                    <h2 id="actions-heading" class="card-title mb-3">{{ __('Fulfillment') }}</h2>
                    @if ($next)
                        @if ($next[0] === 'dispatched' && $blockedByPayment)
                            <p class="alert alert-warn mb-3" data-testid="dispatch-blocked">{{ __('This bank-transfer order cannot be dispatched until verified payments cover the full amount.') }}</p>
                        @endif
                        <form method="POST" action="{{ route('staff.orders.transition', $order) }}" @if ($next[0] === 'dispatched') data-confirm="{{ __('Dispatch order :ref? Stock is deducted and the invoice is issued.', ['ref' => $order->reference]) }}" data-confirm-tone="primary" data-confirm-label="{{ __('Dispatch order') }}" @endif>
                            @csrf<input type="hidden" name="to" value="{{ $next[0] }}">
                            <button class="btn btn-primary w-full" @disabled($next[0] === 'dispatched' && $blockedByPayment)>{{ $next[1] }}</button>
                        </form>
                    @endif
                    @if ($order->fulfillment_status->isOpen())
                        <details class="mt-4 rounded-lg border border-line p-3" @error('reason') open @enderror>
                            <summary class="cursor-pointer font-semibold text-rose-800">{{ __('Cancel order') }}</summary>
                            <form method="POST" action="{{ route('staff.orders.transition', $order) }}" class="mt-3 space-y-3" data-confirm="{{ __('Cancel order :ref? Reserved stock is released.', ['ref' => $order->reference]) }}" data-confirm-label="{{ __('Cancel the order') }}" novalidate>
                                @csrf<input type="hidden" name="to" value="cancelled">
                                <x-field name="reason" as="textarea" rows="2" :label="__('Reason')" required :hint="__('Shown to the pharmacy.')" id="cancel-reason" />
                                @if ($order->paid_minor > 0)<p class="text-sm text-amber-900">{{ __('This order has verified payments. Cancelling creates a finance item so the advance is refunded or kept as credit.') }}</p>@endif
                                <button class="btn btn-danger w-full">{{ __('Cancel the order') }}</button>
                            </form>
                        </details>
                    @endif
                </section>
            @endif

            <section class="card card-body">
                <h2 class="card-title mb-2">{{ __('Delivery details') }}</h2>
                <address class="text-sm not-italic text-slate-700">{{ $order->shipping_snapshot['pharmacy_name'] ?? '' }}<br>{{ $order->shipping_snapshot['contact_name'] ?? '' }}<br><x-ltr>{{ $order->shipping_snapshot['phone'] ?? '' }}</x-ltr><br>{{ $order->shipping_snapshot['address_line'] ?? '' }}<br>{{ trim(($order->shipping_snapshot['area'] ?? '').' '.($order->shipping_snapshot['city'] ?? '')) }}@if (! empty($order->shipping_snapshot['delivery_notes']))<br>{{ $order->shipping_snapshot['delivery_notes'] }}@endif</address>
            </section>
            @if ($order->bank_snapshot)
                <section class="card card-body"><h2 class="card-title mb-2">{{ __('Bank details shown for this order') }}</h2><x-bank-details :bank="$order->bank_snapshot" /></section>
            @endif
            <section class="card card-body"><h2 class="card-title mb-3">{{ __('Timeline') }}</h2><x-timeline :events="$timeline" staff /></section>
        </aside>
    </div>
</x-layouts.staff>
