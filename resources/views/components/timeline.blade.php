@props(['events', 'staff' => false])
@php
    $labels = [
        'placed' => __('Order placed'), 'confirmed' => __('Order confirmed'), 'preparing' => __('Being prepared'), 'dispatched' => __('Dispatched'),
        'delivered' => __('Delivered'), 'cancelled' => __('Cancelled'), 'expired' => __('Cancelled: payment not received in time'), 'invoiced' => __('Invoice issued'),
        'transfer_submitted' => __('Transfer details submitted'), 'payment_verified' => __('Payment confirmed'), 'transfer_rejected' => __('Transfer details not accepted'),
        'cash_collected' => __('Cash collected'), 'payment_reversed' => __('Payment reversed'), 'return_recorded' => __('Return recorded'), 'reservation_review' => __('Reservation window passed — needs review'),
    ];
@endphp
<ol class="space-y-4" aria-label="{{ __('Order timeline') }}">
    @foreach ($events as $event)
        <li class="relative border-s-2 border-navy-200 ps-4">
            <span class="absolute -start-[7px] top-1 size-3 rounded-full border-2 border-white bg-emerald-600" aria-hidden="true"></span>
            <p class="text-sm font-semibold text-navy-900">{{ $labels[$event->type] ?? $event->type }}
                @if (isset($event->data['amount_minor'])) — <x-money :minor="$event->data['amount_minor']" />@endif
                @if (isset($event->data['number'])) — <x-ltr>{{ $event->data['number'] }}</x-ltr>@endif
            </p>
            @if (! empty($event->data['reason']) || ! empty($event->data['message']))<p class="text-sm text-slate-700">{{ $event->data['reason'] ?? $event->data['message'] }}</p>@endif
            <p class="text-xs text-slate-600"><time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</time>@if ($staff && $event->actor) · {{ $event->actor->name }}@endif @if ($staff && ! $event->customer_visible) · <span class="font-medium">{{ __('internal') }}</span>@endif</p>
        </li>
    @endforeach
</ol>
