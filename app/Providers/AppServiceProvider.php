<?php

namespace App\Providers;

use App\Enums\StaffRole;
use App\Http\Middleware\EnsureCanShop;
use App\Http\Middleware\EnsureStaffTwoFactor;
use App\Http\Middleware\EnsureUserType;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Policies\OwnershipPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Strict in development and tests; a hosted demo or production must never fail a page over it.
        Model::preventLazyLoading(app()->environment('local', 'testing'));
        Model::preventSilentlyDiscardingAttributes();

        // Read from config (not env) so it still works after `php artisan optimize` caches the configuration.
        if ($proxies = config('sendian.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
        if (app()->isProduction() || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        foreach (StaffRole::PERMISSIONS as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
        Gate::define('view-order', [OwnershipPolicy::class, 'viewOrder']);
        Gate::define('view-invoice', [OwnershipPolicy::class, 'viewInvoice']);
        Gate::define('view-document', [OwnershipPolicy::class, 'viewDocument']);
        Gate::define('view-receipt', [OwnershipPolicy::class, 'viewReceipt']);

        // Coarse per-address ceiling; the per-account lockout on failed attempts lives in LoginController.
        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('register', fn (Request $r) => Limit::perHour(10)->by($r->ip()));
        RateLimiter::for('password', fn (Request $r) => Limit::perMinute(5)->by($r->ip()));
        RateLimiter::for('uploads', fn (Request $r) => Limit::perMinute(20)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('two-factor', fn (Request $r) => Limit::perMinute(6)->by($r->session()->get('two_factor.user', $r->ip())));

        // Livewire action requests must pass the same gates as the page that rendered the component.
        Livewire::addPersistentMiddleware([EnsureUserType::class, EnsureCanShop::class, EnsureStaffTwoFactor::class, SetLocale::class]);
    }
}
