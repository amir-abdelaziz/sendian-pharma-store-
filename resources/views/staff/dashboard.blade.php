<x-layouts.staff :title="__('Dashboard')">
    <x-page-header :title="__('Dashboard')" :subtitle="__('Queues that need your attention. Each counter opens the matching filtered list.')" />
    @if ($cards === [])
        <x-empty :title="__('Nothing assigned to your role yet')" />
    @else
        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="{{ __('Work queues') }}">
            @foreach ($cards as $card)
                <li>
                    <a href="{{ $card['url'] }}" class="card flex items-center justify-between gap-3 p-4 hover:border-navy-300">
                        <span class="text-sm font-medium text-navy-900">{{ $card['label'] }}</span>
                        <span class="badge badge-{{ $card['count'] > 0 ? $card['tone'] : 'slate' }} text-base tnum" data-testid="counter">{{ $card['count'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($balances)
        <h2 class="card-title mt-8 mb-3">{{ __('Receivables') }}</h2>
        <x-balance-cards :balances="$balances" />
    @endif
    <div class="mt-8 flex items-center justify-between gap-2">
        <h2 class="card-title">{{ __('Unread notifications') }}</h2>
        <a class="link text-sm" href="{{ route('staff.notifications.index') }}">{{ __('All notifications') }}</a>
    </div>
    <div class="mt-3"><x-notification-list :items="$notifications" /></div>
</x-layouts.staff>
