@props(['balances'])
<dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    @foreach ([['invoiced_minor', __('Invoiced'), 'text-navy-900'], ['paid_minor', __('Paid'), 'text-emerald-800'], ['outstanding_minor', __('Outstanding'), 'text-rose-800'], ['unapplied_minor', __('Unapplied credit'), 'text-sky-800']] as [$key, $label, $color])
        <div class="card p-4"><dt class="text-sm text-slate-600">{{ $label }}</dt><dd class="mt-1 text-lg font-bold {{ $color }}" data-testid="balance-{{ $key }}"><x-money :minor="$balances[$key]" /></dd></div>
    @endforeach
</dl>
@if (($balances['credited_minor'] ?? 0) > 0 || ($balances['refunded_minor'] ?? 0) > 0)
    <p class="mt-2 text-sm text-slate-600">{{ __('Credit notes') }}: <x-money :minor="$balances['credited_minor']" /> · {{ __('Refunds') }}: <x-money :minor="$balances['refunded_minor']" /></p>
@endif
