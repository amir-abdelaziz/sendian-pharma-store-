<?php

namespace App\Livewire;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Quantity control on the product page. */
class AddToCart extends Component
{
    #[Locked]
    public int $productId;

    public int|string $quantity = 0;

    public bool $saved = false;

    public function mount(int $productId, int $quantity): void
    {
        $this->productId = $productId;
        $this->quantity = $quantity;
    }

    public function save(mixed $quantity = null): void
    {
        $user = Auth::user();
        abort_unless($user?->canShop(), 403);
        $value = filter_var($quantity ?? $this->quantity, FILTER_VALIDATE_INT);
        if ($value === false || $value < 0) {
            $this->addError('quantity', __('Enter a valid quantity.'));

            return;
        }
        $this->resetErrorBag();
        try {
            app(CartService::class)->setQuantity($user->pharmacy, Product::findOrFail($this->productId), $value);
            $this->quantity = $value;
            $this->saved = true;
            $this->dispatch('cart-updated');
        } catch (BusinessRuleException $e) {
            $this->addError('quantity', $e->getMessage());
        }
    }

    public function step(int $delta): void
    {
        $this->save(max(0, (int) $this->quantity + $delta));
    }

    public function render(): View
    {
        return view('livewire.add-to-cart');
    }
}
