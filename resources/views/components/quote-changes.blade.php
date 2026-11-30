@props(['changes'])
@if ($changes !== [])
    <div class="alert alert-warn mb-5" role="alert" data-testid="cart-changes">
        <div class="min-w-0">
            <p class="font-semibold">{{ __('Some items changed since you last reviewed your cart') }}</p>
            <ul class="mt-2 list-disc space-y-1 ps-5">
                @foreach ($changes as $change)
                    <li>
                        <span class="font-medium">{{ $change['name'] }}:</span>
                        @if ($change['type'] === 'price')
                            {{ __('the price changed from') }} <x-money :minor="$change['old_minor']" /> {{ __('to') }} <x-money :minor="$change['new_minor']" />
                        @elseif ($change['type'] === 'quantity')
                            {{ __('you asked for :requested but only :available is available', ['requested' => $change['requested'], 'available' => $change['available']]) }}
                        @else
                            {{ __('no longer available') }}
                        @endif
                    </li>
                @endforeach
            </ul>
            <button type="button" class="btn btn-sm btn-navy mt-3" wire:click="acceptChanges">{{ __('Update my cart with these changes') }}</button>
        </div>
    </div>
@endif
