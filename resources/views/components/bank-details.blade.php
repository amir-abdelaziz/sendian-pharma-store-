@props(['bank', 'amount' => null, 'reference' => null])
{{-- Bank instructions with copy controls. Account numbers stay LTR inside Arabic text. --}}
<dl class="divide-y divide-line rounded-lg border border-line bg-navy-50/60 text-sm">
    @if ($amount !== null)
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5"><dt class="font-medium text-slate-600">{{ __('Amount to transfer') }}</dt><dd class="flex items-center gap-2 font-bold text-navy-900"><x-money :minor="$amount" /><x-copy :value="\App\Support\Money::toDecimal($amount)" :label="__('Amount to transfer')" /></dd></div>
    @endif
    @if ($reference)
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5"><dt class="font-medium text-slate-600">{{ __('Order reference (write it on the transfer)') }}</dt><dd class="flex items-center gap-2 font-semibold"><x-ltr>{{ $reference }}</x-ltr><x-copy :value="$reference" :label="__('Order reference')" /></dd></div>
    @endif
    @foreach ([['beneficiary_name', __('Beneficiary name'), false], ['bank_name', __('Bank name'), false], ['account_number', __('Account number'), true], ['iban', __('IBAN'), true], ['swift', __('SWIFT / BIC'), true]] as [$key, $label, $ltr])
        @if (! empty($bank[$key]))
            <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5"><dt class="font-medium text-slate-600">{{ $label }}</dt><dd class="flex items-center gap-2 font-semibold">@if ($ltr)<x-ltr>{{ $bank[$key] }}</x-ltr>@else{{ $bank[$key] }}@endif<x-copy :value="$bank[$key]" :label="$label" /></dd></div>
        @endif
    @endforeach
    @if (! empty($bank['instructions']))
        <div class="px-3 py-2.5"><dt class="font-medium text-slate-600">{{ __('Payment instructions') }}</dt><dd class="mt-1 whitespace-pre-line">{{ $bank['instructions'] }}</dd></div>
    @endif
</dl>
