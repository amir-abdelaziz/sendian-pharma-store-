<?php

namespace App\Livewire;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\CheckoutChangedException;
use App\Services\CheckoutService;
use App\Services\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Checkout extends Component
{
    public string $paymentMethod = '';

    public string $note = '';

    /** One key per checkout attempt: a double click or a retried request creates one order. */
    #[Locked]
    public string $idempotencyKey = '';

    public ?string $problem = null;

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();
        $methods = app(Settings::class)->enabledPaymentMethods();
        if (count($methods) === 1) {
            $this->paymentMethod = $methods[0];
        }
    }

    public function acceptChanges(): void
    {
        $user = Auth::user();
        abort_unless($user?->canShop(), 403);
        app(CheckoutService::class)->acknowledgeChanges($user->pharmacy);
        $this->problem = null;
        $this->dispatch('cart-updated');
    }

    public function placeOrder(): mixed
    {
        $user = Auth::user();
        abort_unless($user?->canShop(), 403);
        $this->problem = null;
        $this->resetErrorBag();
        $this->validate(
            ['paymentMethod' => ['required', 'in:bank_transfer,cod'], 'note' => ['nullable', 'string', 'max:500']],
            ['paymentMethod.required' => __('Choose a payment method.'), 'paymentMethod.in' => __('Choose a payment method.')],
        );
        try {
            $order = app(CheckoutService::class)->place($user, $this->paymentMethod, $this->idempotencyKey, trim($this->note) ?: null);
        } catch (CheckoutChangedException $e) {
            $this->problem = $e->getMessage();

            return null;
        } catch (BusinessRuleException $e) {
            if ($e->reasonCode === 'payment_method_unavailable') {
                $this->paymentMethod = '';
                $this->addError('paymentMethod', $e->getMessage());
            } else {
                $this->problem = $e->getMessage();
            }

            return null;
        }
        session()->flash('status', __('Your order :reference was placed.', ['reference' => $order->reference]));

        return $this->redirectRoute('pharmacy.orders.show', $order);
    }

    public function render(): View
    {
        $user = Auth::user();
        abort_unless($user?->canShop(), 403);
        $settings = app(Settings::class);
        $methods = $settings->enabledPaymentMethods();
        if ($this->paymentMethod !== '' && ! in_array($this->paymentMethod, $methods, true)) {
            $this->paymentMethod = '';
        }

        return view('livewire.checkout', [
            'quote' => app(CheckoutService::class)->quote($user->pharmacy),
            'methods' => $methods,
            'bank' => $settings->get(Settings::PAYMENT)['bank'],
            'pharmacy' => $user->pharmacy,
        ]);
    }
}
