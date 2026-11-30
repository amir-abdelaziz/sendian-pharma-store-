@props(['items'])
@php
    $titles = [
        'pharmacy.registered' => __('New pharmacy application: :pharmacy'), 'pharmacy.resubmitted' => __('Corrected documents uploaded: :pharmacy'),
        'order.placed' => __('New order :reference from :pharmacy'), 'order.reservation_review' => __('Order :reference passed its reservation window and needs a decision'),
        'order.return_recorded' => __('Return recorded on order :reference — credit decision needed'), 'transfer.submitted' => __('Transfer details submitted for order :reference'),
    ];
@endphp
@if ($items->isEmpty())
    <x-empty :title="__('No notifications')" />
@else
    <ul class="card divide-y divide-line">
        @foreach ($items as $item)
            <li>
                <a href="{{ route('staff.notifications.open', $item) }}" class="flex items-start gap-3 px-4 py-3 hover:bg-navy-50">
                    <span class="mt-1.5 size-2.5 shrink-0 rounded-full {{ $item->read_at ? 'bg-slate-300' : 'bg-emerald-600' }}" aria-hidden="true"></span>
                    <span class="min-w-0">
                        <span class="block text-sm {{ $item->read_at ? 'text-slate-700' : 'font-semibold text-navy-900' }}">{{ __($titles[$item->type] ?? $item->type, $item->data ?? []) }}</span>
                        <span class="block text-xs text-slate-600">{{ $item->read_at ? __('Read') : __('Unread') }} · <time datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</time></span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
@endif
