<x-layouts.pharmacy :title="__('Invoices')">
    <x-page-header :title="__('Invoices')" />
    @if ($invoices->isEmpty())
        <x-empty :title="__('No invoices yet')" :text="__('An invoice is issued when an order is dispatched.')" />
    @else
        <div class="table-wrap" role="region" aria-label="{{ __('Invoices') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">{{ __('Invoice') }}</th><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Order') }}</th><th scope="col" class="num">{{ __('Total') }}</th><th scope="col" class="num">{{ __('Outstanding') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                <tbody>
                    @foreach ($invoices as $invoice)
                        <tr>
                            <th scope="row" class="px-3 py-2.5 text-start font-semibold"><x-ltr>{{ $invoice->number }}</x-ltr></th>
                            <td>{{ $invoice->issued_on->translatedFormat('j M Y') }}</td>
                            <td><a class="link" href="{{ route('pharmacy.orders.show', $invoice->order_id) }}"><x-ltr>{{ $invoice->order->reference }}</x-ltr></a></td>
                            <td class="num"><x-money :minor="$invoice->total_minor" :currency="$invoice->currency" /></td>
                            <td class="num"><x-money :minor="max(0, $invoice->total_minor - (int) $invoice->settled_minor)" :currency="$invoice->currency" /></td>
                            <td><a class="btn btn-sm btn-secondary" href="{{ route('pharmacy.invoices.show', $invoice) }}">{{ __('View / print') }}<span class="sr-only"> {{ $invoice->number }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $invoices->links() }}</div>
    @endif
</x-layouts.pharmacy>
