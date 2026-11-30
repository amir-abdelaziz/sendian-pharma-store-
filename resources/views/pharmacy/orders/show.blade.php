@php
    use App\Enums\FulfillmentStatus;
    use App\Enums\PaymentMethod;
    $balance = $order->balanceMinor();
    $pending = $order->transferSubmissions->firstWhere('status', 'submitted');
    $canSubmit = $order->payment_method === PaymentMethod::BankTransfer && ($balance > 0 || $order->isCancelled());
@endphp
<x-layouts.pharmacy :title="__('Order :ref', ['ref' => $order->reference])">
    <x-page-header :title="__('Order')" :back="route('pharmacy.orders.index')" :back-label="__('All orders')">
        @if ($order->invoice)<a href="{{ route('pharmacy.invoices.show', $order->invoice) }}" class="btn btn-secondary">{{ __('View invoice') }}</a>@endif
    </x-page-header>
    <div class="card card-body mb-5 flex flex-wrap items-center gap-x-6 gap-y-3">
        <p class="text-lg font-bold text-navy-900"><x-ltr data-testid="order-reference">{{ $order->reference }}</x-ltr></p>
        <p class="flex items-center gap-2 text-sm"><span class="text-slate-600">{{ __('Status') }}:</span> <x-status :value="$order->fulfillment_status" /></p>
        <p class="flex items-center gap-2 text-sm"><span class="text-slate-600">{{ __('Payment') }}:</span> <x-status :value="$order->payment_status" /></p>
        <p class="text-sm"><span class="text-slate-600">{{ __('Method') }}:</span> {{ $order->payment_method->label() }}</p>
        <p class="text-sm"><span class="text-slate-600">{{ __('Placed on') }}:</span> <time datetime="{{ $order->created_at->toIso8601String() }}">{{ $order->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</time></p>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            @if ($order->payment_method === PaymentMethod::BankTransfer && ! $order->isCancelled() && $balance > 0)
                <section class="card card-body" aria-labelledby="pay-heading" data-testid="payment-instructions">
                    <h2 id="pay-heading" class="card-title">{{ __('How to pay') }}</h2>
                    <p class="mt-1 mb-3 text-sm text-slate-700">{{ __('Transfer the amount below to our bank account and write the order reference on the transfer. Your order is dispatched after we confirm the payment.') }}</p>
                    <x-bank-details :bank="$order->bank_snapshot ?? []" :amount="$balance" :reference="$order->reference" />
                    @if ($order->reservation_expires_at && $order->paid_minor === 0 && ! $pending)
                        <p class="mt-3 text-sm text-amber-900">{{ __('We hold the stock for this order until :time. After that the order is cancelled automatically if no payment details were sent.', ['time' => $order->reservation_expires_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i')]) }}</p>
                    @endif
                </section>
            @endif
            @if ($order->payment_method === PaymentMethod::Cod && ! $order->isCancelled() && $balance > 0)
                <section class="card card-body"><h2 class="card-title">{{ __('Cash on delivery') }}</h2><p class="mt-1 text-sm text-slate-700">{{ __('Please have the amount due ready for our delivery representative.') }} <span class="font-semibold">{{ __('Amount due') }}: <x-money :minor="$balance" :currency="$order->currency" /></span></p></section>
            @endif

            @if ($canSubmit)
                <section class="card card-body" aria-labelledby="transfer-heading">
                    <h2 id="transfer-heading" class="card-title">{{ __('Tell us about your transfer') }}</h2>
                    @if ($pending)<p class="alert alert-info mt-3" role="status">{{ __('We received your transfer details and they are being reviewed. You can send another transfer if you paid in parts.') }}</p>@endif
                    <form method="POST" action="{{ route('pharmacy.orders.transfer', $order) }}" enctype="multipart/form-data" class="mt-4 grid gap-4 sm:grid-cols-2" novalidate>
                        @csrf
                        <x-field name="reference" :label="__('Transfer reference')" required ltr :hint="__('The reference number shown on your bank receipt.')" />
                        <x-field name="amount" :label="__('Amount transferred')" ltr inputmode="decimal" :placeholder="\App\Support\Money::toDecimal($balance)" />
                        <x-field name="receipt" as="file" :label="__('Receipt')" accept=".pdf,.jpg,.jpeg,.png" class="sm:col-span-2" :hint="__('PDF, JPG or PNG, up to :size MB. Stored privately.', ['size' => round(config('sendian.uploads.receipt_max_kb') / 1024, 1)])" />
                        <div class="sm:col-span-2"><button class="btn btn-primary">{{ __('Send transfer details') }}</button></div>
                    </form>
                </section>
            @endif

            @if ($order->transferSubmissions->isNotEmpty())
                <section aria-labelledby="subs-heading">
                    <h2 id="subs-heading" class="card-title mb-2">{{ __('Transfer details you sent') }}</h2>
                    <ul class="space-y-2">
                        @foreach ($order->transferSubmissions as $s)
                            <li class="card card-body">
                                <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                                    <p><span class="text-slate-600">{{ __('Reference') }}:</span> <x-ltr class="font-semibold">{{ $s->reference }}</x-ltr> @if ($s->claimed_amount_minor)· <x-money :minor="$s->claimed_amount_minor" :currency="$order->currency" />@endif</p>
                                    <div class="flex items-center gap-2">
                                        <x-badge :tone="['submitted' => 'amber', 'accepted' => 'emerald', 'rejected' => 'rose'][$s->status]">{{ ['submitted' => __('Under review'), 'accepted' => __('Accepted'), 'rejected' => __('Not accepted')][$s->status] }}</x-badge>
                                        @if ($s->receipt_path)<a class="btn btn-sm btn-secondary" href="{{ route('pharmacy.receipts.show', $s) }}" target="_blank" rel="noopener">{{ __('View receipt') }}</a>@endif
                                    </div>
                                </div>
                                @if ($s->review_message)<p class="mt-2 text-sm {{ $s->status === 'rejected' ? 'text-rose-800' : 'text-slate-700' }}"><span class="font-semibold">{{ __('Message from our team') }}:</span> {{ $s->review_message }}</p>@endif
                                @if ($s->status === 'rejected')<p class="mt-1 text-sm text-slate-700">{{ __('You can correct the details and send them again using the form above.') }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section aria-labelledby="items-heading">
                <h2 id="items-heading" class="card-title mb-2">{{ __('Items') }}</h2>
                <x-order-items :order="$order" />
            </section>
        </div>

        <aside class="space-y-5">
            <section class="card card-body" aria-label="{{ __('Totals') }}">
                <x-totals :subtotal="$order->subtotal_minor" :delivery="$order->delivery_fee_minor" :tax="$order->tax_minor" :total="$order->total_minor" :rate-bp="$order->tax_rate_bp" :tax-label="$order->tax_label" :adjustment="$order->adjustment_minor" />
                <dl class="mt-3 space-y-2 border-t border-line pt-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-600">{{ __('Paid') }}</dt><dd><x-money :minor="$order->paid_minor" :currency="$order->currency" /></dd></div>
                    @if ($order->refunded_minor > 0)<div class="flex justify-between gap-4"><dt class="text-slate-600">{{ __('Refunded') }}</dt><dd><x-money :minor="$order->refunded_minor" :currency="$order->currency" /></dd></div>@endif
                    @unless ($order->isCancelled())<div class="flex justify-between gap-4 font-semibold"><dt>{{ __('Amount due') }}</dt><dd data-testid="amount-due"><x-money :minor="$balance" :currency="$order->currency" /></dd></div>@endunless
                </dl>
            </section>
            <section class="card card-body">
                <h2 class="card-title mb-2">{{ __('Delivery details') }}</h2>
                <address class="text-sm not-italic text-slate-700">
                    {{ $order->shipping_snapshot['pharmacy_name'] ?? '' }}<br>{{ $order->shipping_snapshot['contact_name'] ?? '' }}<br>
                    <x-ltr>{{ $order->shipping_snapshot['phone'] ?? '' }}</x-ltr><br>{{ $order->shipping_snapshot['address_line'] ?? '' }}<br>{{ trim(($order->shipping_snapshot['area'] ?? '').' '.($order->shipping_snapshot['city'] ?? '')) }}
                </address>
            </section>
            <section class="card card-body">
                <h2 class="card-title mb-3">{{ __('Tracking') }}</h2>
                <x-timeline :events="$timeline" />
            </section>
            @if ($order->fulfillment_status === FulfillmentStatus::Placed && $order->paid_minor === 0 && ! $pending)
                <form method="POST" action="{{ route('pharmacy.orders.cancel', $order) }}" data-confirm="{{ __('Cancel order :ref? This cannot be undone.', ['ref' => $order->reference]) }}" data-confirm-label="{{ __('Cancel the order') }}">
                    @csrf<button class="btn btn-danger-outline w-full">{{ __('Cancel this order') }}</button>
                </form>
            @endif
        </aside>
    </div>
</x-layouts.pharmacy>
