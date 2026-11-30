@props(['title'])
@php
    $user = auth()->user();
    $canShop = $user->canShop();
    $links = array_filter([
        $canShop ? ['pharmacy.catalog', __('Catalog'), ['pharmacy.catalog', 'pharmacy.product']] : null,
        ['pharmacy.orders.index', __('Orders'), ['pharmacy.orders.*']],
        ['pharmacy.invoices.index', __('Invoices'), ['pharmacy.invoices.*']],
        ['pharmacy.statement', __('Statement'), ['pharmacy.statement']],
        ['pharmacy.status', __('Account status'), ['pharmacy.status']],
        ['pharmacy.profile', __('Profile'), ['pharmacy.profile']],
    ]);
@endphp
<x-layouts.base :title="$title">
    <header class="no-print bg-navy-800 text-white" x-data="{ open: false }">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-2 px-4 py-2.5">
            <a href="{{ route('pharmacy.home') }}" aria-label="{{ __('Sendian pharma store') }}"><x-logo light /></a>
            <div class="flex items-center gap-1">
                @if ($canShop)<livewire:cart-badge />@endif
                <button type="button" class="btn btn-sm text-white hover:bg-white/10 lg:hidden" @click="open = !open" :aria-expanded="open.toString()" aria-controls="pharmacy-nav">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                    <span>{{ __('Menu') }}</span>
                </button>
            </div>
        </div>
        <div id="pharmacy-nav" class="border-t border-white/10 lg:block" :class="open ? 'block' : 'hidden'">
            <nav class="mx-auto flex max-w-7xl flex-col gap-1 px-4 py-2 lg:flex-row lg:items-center" aria-label="{{ __('Main') }}">
                @foreach ($links as [$route, $label, $active])
                    <a href="{{ route($route) }}" class="nav-link" @if (request()->routeIs(...$active)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                <div class="flex flex-wrap items-center gap-1 lg:ms-auto">
                    <span class="px-2 text-sm text-navy-200">{{ $user->pharmacy->name }}</span>
                    <x-locale-switch light />
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-sm text-white hover:bg-white/10">{{ __('Sign out') }}</button></form>
                </div>
            </nav>
        </div>
    </header>
    <main id="main" tabindex="-1" class="mx-auto max-w-7xl px-4 py-6">
        <x-flash />
        {{ $slot }}
    </main>
</x-layouts.base>
