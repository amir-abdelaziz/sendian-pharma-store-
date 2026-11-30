<?php

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\EnsureCanShop;
use App\Http\Middleware\EnsureStaffTwoFactor;
use App\Http\Middleware\EnsureUserType;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class, SecurityHeaders::class]);
        $middleware->alias([
            'type' => EnsureUserType::class,
            'staff.2fa' => EnsureStaffTwoFactor::class,
            'shop' => EnsureCanShop::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->isStaff() ? route('staff.dashboard') : route('pharmacy.home'));
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ? explode(',', (string) env('TRUSTED_PROXIES')) : null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // A rule violation on a classic form post goes back to the form with the message and the entered values.
        $exceptions->render(function (BusinessRuleException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'code' => $e->reasonCode], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        });
        $exceptions->dontReport(BusinessRuleException::class);
    })->create();
