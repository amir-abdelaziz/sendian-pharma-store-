@php
    $types = ['advance_on_cancelled_order' => __('Advance paid on a cancelled order'), 'late_transfer' => __('Transfer for a cancelled order')];
    $resolutions = ['refunded' => __('Refunded to the pharmacy'), 'kept_as_credit' => __('Kept as credit on the account'), 'applied_to_invoice' => __('Applied to another invoice'), 'no_funds_received' => __('No funds were received'), 'other' => __('Other')];
    $canManage = auth()->user()->hasPermission('payments.manage');
@endphp
<x-layouts.staff :title="__('Finance items')">
    <x-page-header :title="__('Finance items')" :subtitle="__('Money situations that need a finance decision: advances on cancelled orders and late transfers.')" />
    <nav class="mb-4 flex gap-1" aria-label="{{ __('Filter') }}">
        <a class="tab" href="{{ route('staff.finance-items.index', ['status' => 'open']) }}" @if ($status === 'open') aria-current="page" @endif>{{ __('Unresolved') }}</a>
        <a class="tab" href="{{ route('staff.finance-items.index', ['status' => 'resolved']) }}" @if ($status === 'resolved') aria-current="page" @endif>{{ __('Resolved') }}</a>
    </nav>
    @if ($items->isEmpty())
        <x-empty :title="$status === 'open' ? __('Nothing waiting for a decision') : __('No resolved items')" />
    @else
        <ul class="space-y-3">
            @foreach ($items as $item)
                <li class="card card-body">
                    <div class="flex flex-wrap items-start justify-between gap-3 text-sm">
                        <div>
                            <p class="font-semibold text-navy-900">{{ $types[$item->type] ?? $item->type }}</p>
                            <p class="mt-1 text-slate-700">{{ $item->pharmacy->name }} @if ($item->order)· <a class="link" href="{{ route('staff.orders.show', $item->order) }}"><x-ltr>{{ $item->order->reference }}</x-ltr></a>@endif @if ($item->payment)· {{ __('Payment') }} <x-ltr>{{ $item->payment->reference }}</x-ltr>@endif @if ($item->transferSubmission)· <a class="link" href="{{ route('staff.transfers.show', $item->transferSubmission) }}">{{ __('Open submission') }}</a>@endif</p>
                            <p class="text-slate-600">{{ $item->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</p>
                            @if ($item->status === 'resolved')<p class="mt-2"><x-badge tone="emerald">{{ $resolutions[$item->resolution] ?? $item->resolution }}</x-badge> {{ $item->resolution_note }} — {{ $item->resolver?->name }}</p>@endif
                        </div>
                        <div class="text-end">@if ($item->amount_minor)<p class="text-lg font-bold"><x-money :minor="$item->amount_minor" /></p>@endif<a class="link" href="{{ route('staff.receivables.show', $item->pharmacy_id) }}">{{ __('Account statement') }}</a></div>
                    </div>
                    @if ($item->status === 'open' && $canManage)
                        <form method="POST" action="{{ route('staff.finance-items.resolve', $item) }}" class="mt-3 flex flex-wrap items-end gap-3 border-t border-line pt-3" novalidate>
                            @csrf
                            <div><label class="field-label" for="res-{{ $item->id }}">{{ __('Resolution') }}</label><select id="res-{{ $item->id }}" name="resolution" class="input">@foreach ($resolutions as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                            <div class="min-w-48 flex-1"><label class="field-label" for="resnote-{{ $item->id }}">{{ __('Resolution note') }}</label><input id="resnote-{{ $item->id }}" name="note" class="input" required maxlength="500"></div>
                            <button class="btn btn-navy">{{ __('Mark resolved') }}</button>
                        </form>
                        <p class="mt-2 text-xs text-slate-600">{{ __('Record the refund or allocation itself on the pharmacy statement page, then mark the item resolved here.') }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $items->links() }}</div>
    @endif
</x-layouts.staff>
