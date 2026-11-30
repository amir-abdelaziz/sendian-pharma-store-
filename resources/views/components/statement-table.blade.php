@props(['lines', 'currency' => null])
@php($types = ['invoice' => __('Invoice'), 'payment' => __('Payment received'), 'credit_note' => __('Credit note'), 'refund' => __('Refund')])
@if ($lines->isEmpty())
    <x-empty :title="__('No transactions in this period')" />
@else
    <div class="table-wrap" role="region" aria-label="{{ __('Statement lines') }}" tabindex="0">
        <table class="table">
            <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('Reference') }}</th><th scope="col">{{ __('Order') }}</th><th scope="col" class="num">{{ __('Debit') }}</th><th scope="col" class="num">{{ __('Credit') }}</th><th scope="col" class="num">{{ __('Balance') }}</th></tr></thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <td><x-ltr>{{ $line['date'] }}</x-ltr></td>
                        <td>{{ $types[$line['type']] }}</td>
                        <td><x-ltr>{{ $line['reference'] }}</x-ltr></td>
                        <td>@if ($line['order_reference'])<x-ltr>{{ $line['order_reference'] }}</x-ltr>@endif</td>
                        <td class="num">@if ($line['debit_minor'])<x-money :minor="$line['debit_minor']" :currency="$currency" />@endif</td>
                        <td class="num">@if ($line['credit_minor'])<x-money :minor="$line['credit_minor']" :currency="$currency" />@endif</td>
                        <td class="num font-semibold"><x-money :minor="$line['balance_minor']" :currency="$currency" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
