<x-layouts.staff :title="__('Orders')">
    <x-page-header :title="__('Orders')" />
    <x-date-filter :from="$filters['from'] ?? null" :to="$filters['to'] ?? null">
        <div class="min-w-40 flex-1"><label for="q" class="field-label">{{ __('Order reference or pharmacy') }}</label><input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="input"></div>
        <div><label for="fulfillment" class="field-label">{{ __('Status') }}</label><select id="fulfillment" name="fulfillment" class="input"><option value="">{{ __('All') }}</option><option value="in_progress" @selected(($filters['fulfillment'] ?? '') === 'in_progress')>{{ __('Confirmed or preparing') }}</option>@foreach (\App\Enums\FulfillmentStatus::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['fulfillment'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="payment" class="field-label">{{ __('Payment') }}</label><select id="payment" name="payment" class="input"><option value="">{{ __('All') }}</option>@foreach (\App\Enums\PaymentStatus::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['payment'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="method" class="field-label">{{ __('Method') }}</label><select id="method" name="method" class="input"><option value="">{{ __('All') }}</option>@foreach (\App\Enums\PaymentMethod::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['method'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="attention" value="1" class="checkbox" @checked($filters['attention'] ?? false)> {{ __('Needs attention') }}</label>
    </x-date-filter>
    @if ($orders->isEmpty())
        <x-empty :title="__('No orders match these filters')" />
    @else
        <div class="table-wrap" role="region" aria-label="{{ __('Orders') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">{{ __('Order') }}</th><th scope="col">{{ __('Pharmacy') }}</th><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Payment') }}</th><th scope="col" class="num">{{ __('Total') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <th scope="row" class="px-3 py-2.5 text-start font-semibold"><x-ltr>{{ $order->reference }}</x-ltr>@if ($order->needs_attention) <x-badge tone="rose">{{ __('Needs attention') }}</x-badge>@endif</th>
                            <td>{{ $order->pharmacy->name }}</td>
                            <td>{{ $order->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</td>
                            <td><x-status :value="$order->fulfillment_status" /></td>
                            <td><x-status :value="$order->payment_status" /> <span class="text-xs text-slate-600">{{ $order->payment_method->label() }}</span></td>
                            <td class="num"><x-money :minor="$order->total_minor" :currency="$order->currency" /></td>
                            <td><a class="btn btn-sm btn-secondary" href="{{ route('staff.orders.show', $order) }}">{{ __('Open') }}<span class="sr-only"> {{ $order->reference }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.staff>
