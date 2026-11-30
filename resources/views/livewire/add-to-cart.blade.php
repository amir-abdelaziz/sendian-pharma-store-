<div>
    <div class="flex flex-wrap items-center gap-3">
        <div class="qty" role="group" aria-label="{{ __('Quantity') }}">
            <button type="button" wire:click="step(-1)" @disabled((int) $quantity <= 0) aria-label="{{ __('Decrease quantity') }}">−</button>
            <input id="product-qty" type="number" inputmode="numeric" min="0" step="1" value="{{ $quantity }}" wire:key="pq-{{ $quantity }}" wire:change="save($event.target.value)" aria-label="{{ __('Quantity') }}" dir="ltr" @error('quantity') aria-invalid="true" aria-describedby="product-qty-error" @enderror>
            <button type="button" wire:click="step(1)" aria-label="{{ __('Increase quantity') }}">+</button>
        </div>
        @if ((int) $quantity === 0)
            <button type="button" class="btn btn-primary" wire:click="save(1)">{{ __('Add to cart') }}</button>
        @else
            <a href="{{ route('pharmacy.cart') }}" class="btn btn-navy">{{ __('Go to cart') }}</a>
        @endif
    </div>
    <p class="mt-2 text-sm font-medium text-emerald-800" aria-live="polite">@if ($saved && (int) $quantity > 0){{ __('Cart updated: :n in your cart.', ['n' => $quantity]) }}@elseif ($saved){{ __('Removed from your cart.') }}@endif</p>
    @error('quantity')<p id="product-qty-error" class="field-error" role="alert">{{ $message }}</p>@enderror
</div>
