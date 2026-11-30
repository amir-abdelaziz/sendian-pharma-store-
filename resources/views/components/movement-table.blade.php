@props(['movements', 'showProduct' => true])
@if ($movements->isEmpty())
    <x-empty :title="__('No movements')" />
@else
    <div class="table-wrap" role="region" aria-label="{{ __('Stock movements') }}" tabindex="0">
        <table class="table">
            <thead><tr><th scope="col">{{ __('Date') }}</th>@if ($showProduct)<th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Batch number') }}</th>@endif<th scope="col">{{ __('Type') }}</th><th scope="col" class="num">{{ __('On hand') }}</th><th scope="col" class="num">{{ __('Reserved') }}</th><th scope="col" class="num">{{ __('After (on hand / reserved)') }}</th><th scope="col">{{ __('Order') }}</th><th scope="col">{{ __('By') }}</th><th scope="col">{{ __('Note') }}</th></tr></thead>
            <tbody>
                @foreach ($movements as $m)
                    <tr>
                        <td>{{ $m->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</td>
                        @if ($showProduct)<td>{{ $m->product->name }}</td><td><a class="link" href="{{ route('staff.inventory.show', $m->inventory_batch_id) }}"><x-ltr>{{ $m->batch->batch_number }}</x-ltr></a></td>@endif
                        <td>{{ $m->type->label() }}</td>
                        <td class="num"><x-ltr>{{ $m->on_hand_delta > 0 ? '+' : '' }}{{ $m->on_hand_delta }}</x-ltr></td>
                        <td class="num"><x-ltr>{{ $m->reserved_delta > 0 ? '+' : '' }}{{ $m->reserved_delta }}</x-ltr></td>
                        <td class="num"><x-ltr>{{ $m->on_hand_after }} / {{ $m->reserved_after }}</x-ltr></td>
                        <td>@if ($m->order)<x-ltr>{{ $m->order->reference }}</x-ltr>@endif</td>
                        <td>{{ $m->actor?->name ?? __('System') }}</td>
                        <td>{{ $m->reason }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
