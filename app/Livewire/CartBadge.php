<?php

namespace App\Livewire;

use App\Services\CartService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

class CartBadge extends Component
{
    #[On('cart-updated')]
    public function refresh(): void {}

    public function render(): View
    {
        $user = Auth::user();

        return view('livewire.cart-badge', ['count' => $user?->pharmacy ? app(CartService::class)->count($user->pharmacy) : 0]);
    }
}
