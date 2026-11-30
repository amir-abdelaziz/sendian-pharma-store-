<div>
    <x-page-header :title="__('Checkout')" :back="route('pharmacy.cart')" :back-label="__('Back to cart')" />
    @if ($quote['empty'])
        <x-empty :title="__('Your cart is empty')"><a href="{{ route('pharmacy.catalog') }}" class="btn btn-primary">{{ __('Browse the catalog') }}</a></x-empty>
    @else
        @if ($problem)<div class="alert alert-error mb-4" role="alert"><p>{{ $problem }}</p></div>@endif
        <x-quote-changes :changes="$quote['changes']" />
        <form wire:submit="placeOrder" class="grid gap-5 lg:grid-cols-3" novalidate>
            <div class="space-y-5 lg:col-span-2">
                <section class="card card-body" aria-labelledby="delivery-heading">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="delivery-heading" class="card-title">{{ __('Delivery details') }}</h2>
                        <a href="{{ route('pharmacy.profile') }}" class="link text-sm">{{ __('Edit') }}</a>
                    </div>
                    <dl class="dl mt-3">
                        <dt>{{ __('Pharmacy') }}</dt><dd>{{ $pharmacy->name }}</dd>
                        <dt>{{ __('Contact person') }}</dt><dd>{{ $pharmacy->contact_name }}</dd>
                        <dt>{{ __('Phone number') }}</dt><dd><x-ltr>{{ $pharmacy->phone }}</x-ltr></dd>
                        <dt>{{ __('Delivery address') }}</dt><dd>{{ $pharmacy->address_line }}, {{ $pharmacy->area ? $pharmacy->area.', ' : '' }}{{ $pharmacy->city }}</dd>
                        @if ($pharmacy->delivery_notes)<dt>{{ __('Delivery notes') }}</dt><dd>{{ $pharmacy->delivery_notes }}</dd>@endif
                    </dl>
                </section>

                <section class="card card-body" aria-labelledby="payment-heading">
                    <h2 id="payment-heading" class="card-title">{{ __('Payment method') }}</h2>
                    @if ($methods === [])
                        <div class="alert alert-warn mt-3" role="status" data-testid="no-payment-methods"><p>{{ __('Checkout is temporarily unavailable because no payment method is enabled. Your cart is saved — please try again later or contact us.') }}</p></div>
                    @else
                        <fieldset class="mt-3 space-y-3" @error('paymentMethod') aria-invalid="true" aria-describedby="payment-error" @enderror>
                            <legend class="sr-only">{{ __('Payment method') }}</legend>
                            @foreach ($methods as $method)
                                <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 {{ $paymentMethod === $method ? 'border-emerald-600 bg-emerald-50/60' : 'border-line' }}">
                                    <input type="radio" name="paymentMethod" value="{{ $method }}" wire:model.live="paymentMethod" class="mt-1 size-5 accent-emerald-700">
                                    <span>
                                        <span class="block font-semibold text-navy-900">{{ \App\Enums\PaymentMethod::from($method)->label() }}</span>
                                        <span class="block text-sm text-slate-600">{{ $method === 'bank_transfer' ? __('Transfer the total to our bank account. The order is dispatched after we confirm the payment.') : __('Pay in cash when the order is delivered.') }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </fieldset>
                        @error('paymentMethod')<p id="payment-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                        @if ($paymentMethod === 'bank_transfer')
                            <div class="mt-4" data-testid="bank-details">
                                <p class="mb-2 text-sm text-slate-700">{{ __('Our bank details. You will get an order reference to write on the transfer after you place the order.') }}</p>
                                <x-bank-details :bank="$bank" :amount="$quote['total_minor']" />
                            </div>
                        @endif
                    @endif
                </section>

                <section class="card card-body">
                    <label for="order-note" class="field-label">{{ __('Note for this order') }} <span class="font-normal text-slate-500">({{ __('optional') }})</span></label>
                    <textarea id="order-note" class="input" rows="2" maxlength="500" wire:model="note"></textarea>
                    @error('note')<p class="field-error">{{ $message }}</p>@enderror
                </section>
            </div>
            <aside class="card card-body h-fit" aria-label="{{ __('Order summary') }}">
                <h2 class="card-title mb-3">{{ __('Order summary') }}</h2>
                <ul class="mb-3 divide-y divide-line text-sm">
                    @foreach ($quote['lines'] as $line)
                        <li class="flex justify-between gap-3 py-2"><span class="min-w-0">{{ $line['name'] }} <span class="text-slate-600">× <x-ltr>{{ $line['quantity'] }}</x-ltr></span></span><x-money :minor="$line['line_total_minor']" /></li>
                    @endforeach
                </ul>
                <x-totals :subtotal="$quote['subtotal_minor']" :delivery="$quote['delivery_fee_minor']" :tax="$quote['tax_minor']" :total="$quote['total_minor']" :rate-bp="$quote['tax_rate_bp']" />
                <button type="submit" class="btn btn-primary mt-4 w-full" @disabled($methods === [] || $quote['changes'] !== []) wire:loading.attr="disabled" wire:target="placeOrder">
                    <span wire:loading.remove wire:target="placeOrder">{{ __('Place order') }}</span>
                    <span wire:loading wire:target="placeOrder">{{ __('Placing your order…') }}</span>
                </button>
                @if ($quote['changes'] !== [])<p class="mt-2 text-sm text-slate-700">{{ __('Review the changes above before placing the order.') }}</p>@endif
            </aside>
        </form>
    @endif
</div>
