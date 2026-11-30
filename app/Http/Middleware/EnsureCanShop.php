<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trade pricing, cart and checkout need an active pharmacy with a verified
 * email. Evaluated on every request, so a suspension takes effect inside an
 * already open session.
 */
class EnsureCanShop
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            return $request->expectsJson() ? abort(403) : redirect()->route('verification.notice');
        }
        if (! $user->canShop()) {
            return $request->expectsJson() || $request->hasHeader('X-Livewire')
                ? abort(403, __('Your account is not currently able to place orders.'))
                : redirect()->route('pharmacy.status');
        }

        return $next($request);
    }
}
