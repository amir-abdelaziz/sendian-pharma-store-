<div>
    <x-page-header :title="__('Cart')" />
    @if ($quote['empty'])
        <x-empty :title="__('Your cart is empty')" :text="__('Add products from the catalog. Your cart is saved to your account.')">
            <a href="{{ route('pharmacy.catalog') }}" class="btn btn-primary">{{ __('Browse the catalog') }}</a>
        </x-empty>
    @else
        <x-quote-changes :changes="$quote['changes']" />
        <div class="grid gap-5 lg:grid-cols-3">
            <ul class="space-y-3 lg:col-span-2" aria-label="{{ __('Items in your cart') }}">
                @foreach ($quote['lines'] as $line)
                    <li class="card card-body" wire:key="line-{{ $line['product_id'] }}">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="text-sm font-semibold"><a class="hover:underline" href="{{ route('pharmacy.product', $line['product_id']) }}">{{ $line['name'] }}</a></h2>
                                <p class="mt-1 text-xs text-slate-600">{{ __('Barcode') }}: <x-ltr>{{ $line['barcode'] }}</x-ltr> · {{ $line['unit'] }}</p>
                                <p class="mt-1 text-sm"><x-money :minor="$line['unit_price_minor']" /> <span class="text-slate-600">× <x-ltr>{{ $line['quantity'] }}</x-ltr></span></p>
                                @if ($line['issue'] === 'unavailable')<p class="field-error">{{ __('This product is no longer available.') }}</p>
                                @elseif ($line['issue'] === 'insufficient')<p class="field-error">{{ __('Only :n available right now.', ['n' => $line['available']]) }}</p>
                                @elseif ($line['issue'] === 'price')<p class="field-error">{{ __('The price changed since you added this item.') }}</p>@endif
                                @error('qty.'.$line['product_id'])<p id="qty-error-{{ $line['product_id'] }}" class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="flex flex-col items-end gap-2">
                                <p class="text-base font-bold text-navy-900"><x-money :minor="$line['line_total_minor']" /></p>
                                <x-qty :product-id="$line['product_id']" :name="$line['name']" :value="$line['quantity']" />
                                <button type="button" class="btn btn-sm btn-danger-outline" wire:click="remove({{ $line['product_id'] }})" wire:confirm="{{ __('Remove :product from your cart?', ['product' => $line['name']]) }}">{{ __('Remove') }}<span class="sr-only"> {{ $line['name'] }}</span></button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <aside class="card card-body h-fit" aria-label="{{ __('Order summary') }}">
                <h2 class="card-title mb-3">{{ __('Order summary') }}</h2>
                <x-totals :subtotal="$quote['subtotal_minor']" :delivery="$quote['delivery_fee_minor']" :tax="$quote['tax_minor']" :total="$quote['total_minor']" :rate-bp="$quote['tax_rate_bp']" />
                @if ($quote['changes'] === [])
                    <a href="{{ route('pharmacy.checkout') }}" class="btn btn-primary mt-4 w-full">{{ __('Continue to checkout') }}</a>
                @else
                    <p class="mt-4 text-sm text-slate-700">{{ __('Review the changes above before continuing.') }}</p>
                @endif
                <a href="{{ route('pharmacy.catalog') }}" class="btn btn-secondary mt-2 w-full">{{ __('Continue shopping') }}</a>
            </aside>
        </div>
    @endif
</div>
