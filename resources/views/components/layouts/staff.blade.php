@props(['title'])
@php
    $user = auth()->user();
    $groups = [
        __('Overview') => [
            ['staff.dashboard', __('Dashboard'), null, ['staff.dashboard']],
            ['staff.notifications.index', __('Notifications'), null, ['staff.notifications.*']],
        ],
        __('Pharmacies') => [
            ['staff.pharmacies.index', __('Pharmacy accounts'), 'pharmacies.view', ['staff.pharmacies.*']],
        ],
        __('Catalog') => [
            ['staff.products.index', __('Products'), 'catalog.manage', ['staff.products.*']],
            [['staff.references.index', 'categories'], __('Categories'), 'catalog.manage', []],
            [['staff.references.index', 'manufacturers'], __('Manufacturers'), 'catalog.manage', []],
            [['staff.references.index', 'agents'], __('Agents'), 'catalog.manage', []],
            ['staff.imports.index', __('Excel import'), 'catalog.manage', ['staff.imports.*']],
        ],
        __('Warehouse') => [
            ['staff.inventory.index', __('Stock batches'), 'inventory.manage', ['staff.inventory.index', 'staff.inventory.show', 'staff.inventory.create']],
            ['staff.inventory.movements', __('Stock movements'), 'inventory.manage', ['staff.inventory.movements']],
        ],
        __('Sales') => [
            ['staff.orders.index', __('Orders'), 'orders.view', ['staff.orders.*']],
        ],
        __('Finance') => [
            ['staff.transfers.index', __('Transfer review'), 'payments.view', ['staff.transfers.*']],
            ['staff.cod.index', __('Cash collection'), 'payments.view', ['staff.cod.*']],
            ['staff.receivables.index', __('Receivables'), 'payments.view', ['staff.receivables.*']],
            ['staff.finance-items.index', __('Finance items'), 'payments.view', ['staff.finance-items.*']],
            ['staff.exports.index', __('Exports'), 'exports.finance', ['staff.exports.*']],
        ],
        __('Administration') => [
            ['staff.settings.payment', __('Payment settings'), 'settings.manage', ['staff.settings.payment']],
            ['staff.settings.staff', __('Team'), 'staff.manage', ['staff.settings.staff']],
            ['staff.settings.audit', __('Audit history'), 'audit.view', ['staff.settings.audit']],
            ['staff.two-factor.show', __('My security'), null, ['staff.two-factor.*']],
        ],
    ];
@endphp
<x-layouts.base :title="$title" body-class="lg:flex">
    <div class="no-print bg-navy-900 text-white lg:sticky lg:top-0 lg:h-screen lg:w-64 lg:shrink-0 lg:overflow-y-auto" x-data="{ open: false }">
        <div class="flex items-center justify-between gap-2 px-4 py-3">
            <a href="{{ route('staff.dashboard') }}" aria-label="{{ __('Sendian pharma store') }}"><x-logo light /></a>
            <div class="flex items-center gap-1 lg:hidden">
                <livewire:notification-bell />
                <button type="button" class="btn btn-sm text-white hover:bg-white/10" @click="open = !open" :aria-expanded="open.toString()" aria-controls="staff-nav">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                    <span>{{ __('Menu') }}</span>
                </button>
            </div>
        </div>
        <nav id="staff-nav" class="px-3 pb-4 lg:block" :class="open ? 'block' : 'hidden'" aria-label="{{ __('Staff') }}">
            @foreach ($groups as $heading => $items)
                @php($visible = array_filter($items, fn ($i) => $i[2] === null || $user->hasPermission($i[2])))
                @if ($visible)
                    <p class="mt-4 mb-1 px-3 text-[11px] font-semibold tracking-wider text-navy-300 uppercase">{{ $heading }}</p>
                    @foreach ($visible as [$route, $label, $permission, $active])
                        @php($current = is_array($route) ? (request()->routeIs('staff.references.*') && request()->route('type') === $route[1]) : request()->routeIs(...$active))
                        <a href="{{ is_array($route) ? route($route[0], $route[1]) : route($route) }}" class="nav-link" @if ($current) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                @endif
            @endforeach
        </nav>
    </div>
    <div class="min-w-0 flex-1">
        <header class="no-print flex flex-wrap items-center justify-end gap-1 border-b border-line bg-white px-4 py-2">
            <span class="me-auto text-sm text-slate-600"><span class="font-semibold text-navy-900">{{ $user->name }}</span> · {{ $user->staff_role->label() }}</span>
            <span class="hidden lg:block"><livewire:notification-bell /></span>
            <x-locale-switch />
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-sm btn-ghost">{{ __('Sign out') }}</button></form>
        </header>
        <main id="main" tabindex="-1" class="mx-auto max-w-7xl px-4 py-6">
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</x-layouts.base>
