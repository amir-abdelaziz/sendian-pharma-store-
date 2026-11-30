<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Separates the pharmacy portal from the staff portal and ejects deactivated users mid-session. */
class EnsureUserType
{
    public function handle(Request $request, Closure $next, string $type): Response
    {
        $user = $request->user();
        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => __('This account has been deactivated.')]);
        }
        if ($user->type !== $type) {
            return redirect()->route($user->isStaff() ? 'staff.dashboard' : 'pharmacy.home');
        }

        return $next($request);
    }
}
