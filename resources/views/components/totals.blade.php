@props(['subtotal', 'delivery', 'tax', 'total', 'rateBp' => 0, 'taxLabel' => null, 'adjustment' => 0])
<dl class="space-y-2 text-sm">
    <div class="flex justify-between gap-4"><dt class="text-slate-600">{{ __('Subtotal') }}</dt><dd><x-money :minor="$subtotal" /></dd></div>
    <div class="flex justify-between gap-4"><dt class="text-slate-600">{{ __('Delivery') }}</dt><dd>@if ($delivery === 0){{ __('Free') }}@else<x-money :minor="$delivery" />@endif</dd></div>
    @if ($adjustment !== 0)<div class="flex justify-between gap-4"><dt class="text-slate-600">{{ __('Adjustment') }}</dt><dd><x-money :minor="$adjustment" /></dd></div>@endif
    <div class="flex justify-between gap-4"><dt class="text-slate-600">{{ $taxLabel ?? config('sendian.tax.label') }} (<x-ltr>{{ rtrim(rtrim(number_format($rateBp / 100, 2), '0'), '.') }}%</x-ltr>)</dt><dd><x-money :minor="$tax" /></dd></div>
    <div class="flex justify-between gap-4 border-t border-line pt-2 text-base font-bold text-navy-900"><dt>{{ __('Total') }}</dt><dd data-testid="order-total"><x-money :minor="$total" /></dd></div>
</dl>
