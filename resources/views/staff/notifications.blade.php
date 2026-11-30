<x-layouts.staff :title="__('Notifications')">
    <x-page-header :title="__('Notifications')">
        <form method="POST" action="{{ route('staff.notifications.read-all') }}">@csrf<button class="btn btn-secondary">{{ __('Mark all as read') }}</button></form>
    </x-page-header>
    <nav class="mb-4 flex gap-1" aria-label="{{ __('Filter') }}">
        <a class="tab" href="{{ route('staff.notifications.index') }}" @if (request('filter') !== 'unread') aria-current="page" @endif>{{ __('All') }}</a>
        <a class="tab" href="{{ route('staff.notifications.index', ['filter' => 'unread']) }}" @if (request('filter') === 'unread') aria-current="page" @endif>{{ __('Unread') }}</a>
    </nav>
    <x-notification-list :items="$items" />
    <div class="mt-4">{{ $items->links() }}</div>
</x-layouts.staff>
