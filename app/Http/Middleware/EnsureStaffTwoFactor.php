<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Staff must have two-factor authentication set up when the environment requires it (always in production). */
class EnsureStaffTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (config('sendian.staff.require_two_factor') && ! $user->hasTwoFactorEnabled()) {
            return redirect()->route('staff.two-factor.show')->with('status', __('Set up two-factor authentication to continue.'));
        }

        return $next($request);
    }
}
