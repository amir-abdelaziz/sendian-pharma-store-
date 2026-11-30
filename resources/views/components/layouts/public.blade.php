<x-layouts.base :title="$title ?? null">
    <header class="border-b border-line bg-white">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2 px-4 py-3">
            <a href="{{ route('home') }}" aria-label="{{ __('Sendian pharma store') }}"><x-logo /></a>
            <nav class="flex flex-wrap items-center gap-1" aria-label="{{ __('Main') }}">
                <x-locale-switch />
                @auth
                    <a href="{{ auth()->user()->isStaff() ? route('staff.dashboard') : route('pharmacy.home') }}" class="btn btn-sm btn-navy">{{ __('My account') }}</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-sm btn-ghost">{{ __('Sign in') }}</a>
                    <a href="{{ route('register') }}" class="btn btn-sm btn-primary">{{ __('Register a pharmacy') }}</a>
                @endauth
            </nav>
        </div>
    </header>
    <main id="main" tabindex="-1">{{ $slot }}</main>
    <footer class="mt-10 border-t border-line bg-white">
        <div class="mx-auto max-w-6xl px-4 py-6 text-sm text-slate-600">© {{ date('Y') }} {{ __('Sendian pharma store') }} — {{ __('Wholesale ordering for licensed pharmacies.') }}</div>
    </footer>
</x-layouts.base>
