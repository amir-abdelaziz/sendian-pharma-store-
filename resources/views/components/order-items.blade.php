@props(['order'])
<div class="table-wrap" role="region" aria-label="{{ __('Order items') }}" tabindex="0">
    <table class="table">
        <thead><tr><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Barcode') }}</th><th scope="col" class="num">{{ __('Unit price') }}</th><th scope="col" class="num">{{ __('Quantity') }}</th><th scope="col" class="num">{{ __('Line total') }}</th></tr></thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <th scope="row" class="px-3 py-2.5 text-start font-medium">{{ $item->product_name }} <span class="block text-xs font-normal text-slate-600">{{ $item->manufacturer_name }} · {{ $item->unit }}</span>
                        @if ($item->returned_quantity > 0)<span class="mt-1 block text-xs font-medium text-orange-800">{{ __('Returned: :n', ['n' => $item->returned_quantity]) }}</span>@endif
                    </th>
                    <td><x-ltr>{{ $item->barcode }}</x-ltr></td>
                    <td class="num"><x-money :minor="$item->unit_price_minor" :currency="$order->currency" /></td>
                    <td class="num"><x-ltr>{{ $item->quantity }}</x-ltr></td>
                    <td class="num"><x-money :minor="$item->line_total_minor" :currency="$order->currency" /></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
