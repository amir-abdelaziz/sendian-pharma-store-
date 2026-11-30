@php($tone = ['submitted' => 'amber', 'accepted' => 'emerald', 'rejected' => 'rose'])
@php($label = ['submitted' => __('Under review'), 'accepted' => __('Accepted'), 'rejected' => __('Rejected')])
<x-layouts.staff :title="__('Transfer review')">
    <x-page-header :title="__('Transfer review')" :subtitle="__('Match each submission against money actually received in the bank account before accepting it.')" />
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2" role="search">
        <div class="min-w-40 flex-1"><label for="q" class="field-label">{{ __('Transfer or order reference') }}</label><input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="input"></div>
        <div><label for="status" class="field-label">{{ __('Status') }}</label><select id="status" name="status" class="input"><option value="">{{ __('All') }}</option>@foreach ($label as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <button class="btn btn-secondary">{{ __('Filter') }}</button>
    </form>
    @if ($items->isEmpty())
        <x-empty :title="__('No transfer submissions in this view')" />
    @else
        <div class="table-wrap" role="region" aria-label="{{ __('Transfer submissions') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">{{ __('Submitted on') }}</th><th scope="col">{{ __('Order') }}</th><th scope="col">{{ __('Pharmacy') }}</th><th scope="col">{{ __('Transfer reference') }}</th><th scope="col" class="num">{{ __('Claimed') }}</th><th scope="col" class="num">{{ __('Order balance') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                <tbody>
                    @foreach ($items as $s)
                        <tr>
                            <td>{{ $s->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</td>
                            <th scope="row" class="px-3 py-2.5 text-start font-semibold"><x-ltr>{{ $s->order->reference }}</x-ltr>@if ($s->order->isCancelled()) <x-badge tone="rose">{{ __('Order cancelled') }}</x-badge>@endif</th>
                            <td>{{ $s->pharmacy->name }}</td>
                            <td><x-ltr>{{ $s->reference }}</x-ltr></td>
                            <td class="num">@if ($s->claimed_amount_minor)<x-money :minor="$s->claimed_amount_minor" />@else—@endif</td>
                            <td class="num"><x-money :minor="$s->order->balanceMinor()" /></td>
                            <td><x-badge :tone="$tone[$s->status]">{{ $label[$s->status] }}</x-badge></td>
                            <td><a class="btn btn-sm btn-secondary" href="{{ route('staff.transfers.show', $s) }}">{{ $s->status === 'submitted' ? __('Review') : __('Open') }}<span class="sr-only"> {{ $s->order->reference }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $items->links() }}</div>
    @endif
</x-layouts.staff>
