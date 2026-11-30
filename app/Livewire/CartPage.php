<?php

namespace App\Livewire;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class CartPage extends Component
{
    /** @var array<int, int|string> */
    public array $quantities = [];

    public function setQuantity(int $productId, mixed $quantity): void
    {
        $user = Auth::user();
        abort_unless($user?->canShop(), 403);
        $value = filter_var($quantity, FILTER_VALIDATE_INT);
        if ($value === false || $value < 0) {
            $this->addError('qty.'.$productId, __('Enter a valid quantity.'));

            return;
        }
        $this->resetErrorBag('qty.'.$productId);
        try {
            app(CartService::class)->setQuantity($user->pharmacy, Product::findOrFail($productId), $value);
            $this->dispatch('cart-updated');
        } catch (BusinessRuleException $e) {
            $this->addError('qty.'.$productId, $e->getMessage());
        }
    }

    public function step(int $productId, int $delta): void
    {
        $current = (int) (app(CartService::class)->quantities(Auth::user()->pharmacy)[$productId] ?? 0);
        $this->setQuantity($productId, max(0, $current + $delta));
    }

    public function remove(int $productId): void
    {
        $this->setQuantity($productId, 0);
    }

    public function acceptChanges(): void
    {
        $user = Auth::user();
        abort_unless($user?->canShop(), 403);
        app(CheckoutService::class)->acknowledgeChanges($user->pharmacy);
        $this->dispatch('cart-updated');
    }

    public function render(): View
    {
        $user = Auth::user();
        abort_unless($user?->canShop(), 403);
        $quote = app(CheckoutService::class)->quote($user->pharmacy);
        foreach ($quote['lines'] as $line) {
            $this->quantities[$line['product_id']] = $line['quantity'];
        }

        return view('livewire.cart-page', ['quote' => $quote]);
    }
}
