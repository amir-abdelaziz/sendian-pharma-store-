@props(['productId', 'name', 'value', 'max' => null, 'disabled' => false, 'stepAction' => 'step', 'setAction' => 'setQuantity'])
{{-- Quantity stepper: large touch targets, direct typing, keyboard friendly. --}}
<div class="qty" role="group" aria-label="{{ __('Quantity of :product', ['product' => $name]) }}">
    <button type="button" wire:click="{{ $stepAction }}({{ $productId }}, -1)" wire:loading.attr="disabled" @disabled($disabled || $value <= 0) aria-label="{{ __('Decrease quantity of :product', ['product' => $name]) }}">−</button>
    <input type="number" inputmode="numeric" min="0" step="1" value="{{ $value }}" wire:key="qty-{{ $productId }}-{{ $value }}"
        wire:change="{{ $setAction }}({{ $productId }}, $event.target.value)" wire:keydown.enter.prevent="{{ $setAction }}({{ $productId }}, $event.target.value)"
        aria-label="{{ __('Quantity of :product', ['product' => $name]) }}" @disabled($disabled) dir="ltr"
        @error('qty.'.$productId) aria-invalid="true" aria-describedby="qty-error-{{ $productId }}" @enderror>
    <button type="button" wire:click="{{ $stepAction }}({{ $productId }}, 1)" wire:loading.attr="disabled" @disabled($disabled) aria-label="{{ __('Increase quantity of :product', ['product' => $name]) }}">+</button>
</div>
