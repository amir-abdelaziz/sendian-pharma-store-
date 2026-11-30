<a href="{{ route('staff.notifications.index', ['filter' => 'unread']) }}" class="btn btn-sm btn-ghost relative max-lg:text-white max-lg:hover:bg-white/10" wire:poll.60s>
    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 9a6 6 0 1 1 12 0c0 5 2 6 2 6H4s2-1 2-6Z"/><path d="M10 19a2 2 0 0 0 4 0"/></svg>
    <span class="sr-only">{{ __('Notifications') }}</span>
    @if ($count > 0)
        <span class="grid min-w-5 place-items-center rounded-full bg-rose-600 px-1 text-xs font-bold text-white tnum" data-testid="unread-count">{{ $count > 99 ? '99+' : $count }}</span>
        <span class="sr-only">{{ trans_choice('{1} one unread|[2,*] :count unread', $count, ['count' => $count]) }}</span>
    @endif
</a>
