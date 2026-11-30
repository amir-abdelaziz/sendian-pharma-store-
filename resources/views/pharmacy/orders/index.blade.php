<x-layouts.pharmacy :title="__('Orders')">
    <x-page-header :title="__('Orders')" :subtitle="__('Your purchase history.')" />
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2" role="search">
        <div><label for="q" class="field-label">{{ __('Order reference') }}</label><input id="q" name="q" type="search" value="{{ request('q') }}" class="input" dir="ltr"></div>
        <button class="btn btn-secondary">{{ __('Search') }}</button>
    </form>
    @if ($orders->isEmpty())
        <x-empty :title="__('No orders yet')" :text="__('Orders you place will appear here.')" />
    @else
        <div class="table-wrap" role="region" aria-label="{{ __('Orders') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">{{ __('Order') }}</th><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Payment') }}</th><th scope="col" class="num">{{ __('Total') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <th scope="row" class="px-3 py-2.5 text-start font-semibold"><x-ltr>{{ $order->reference }}</x-ltr></th>
                            <td><time datetime="{{ $order->created_at->toDateString() }}">{{ $order->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y') }}</time></td>
                            <td><x-status :value="$order->fulfillment_status" /></td>
                            <td><x-status :value="$order->payment_status" /> <span class="text-xs text-slate-600">{{ $order->payment_method->label() }}</span></td>
                            <td class="num"><x-money :minor="$order->total_minor" :currency="$order->currency" /></td>
                            <td><a class="btn btn-sm btn-secondary" href="{{ route('pharmacy.orders.show', $order) }}">{{ __('Open') }}<span class="sr-only"> {{ $order->reference }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.pharmacy>
