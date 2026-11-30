@php
    use App\Support\Money;
    $canManage = auth()->user()->hasPermission('payments.manage');
    $decision = old('decision');
@endphp
<x-layouts.staff :title="__('Transfer review')">
    <x-page-header :title="__('Transfer submission')" :subtitle="$order->pharmacy->name" :back="route('staff.transfers.index', ['status' => 'submitted'])" :back-label="__('Transfers to review')">
        <x-badge :tone="['submitted' => 'amber', 'accepted' => 'emerald', 'rejected' => 'rose'][$submission->status]">{{ ['submitted' => __('Under review'), 'accepted' => __('Accepted'), 'rejected' => __('Rejected')][$submission->status] }}</x-badge>
    </x-page-header>
    @if ($order->isCancelled())<p class="alert alert-warn mb-5" role="alert">{{ __('This order is cancelled. If the money was received, accepting it records the payment and opens a finance item so it is refunded or kept as credit.') }}</p>@endif
    <div class="grid gap-5 lg:grid-cols-2">
        <section class="card card-body" aria-labelledby="claim-heading">
            <h2 id="claim-heading" class="card-title mb-3">{{ __('What the pharmacy sent') }}</h2>
            <dl class="dl">
                <dt>{{ __('Order') }}</dt><dd><a class="link" href="{{ route('staff.orders.show', $order) }}"><x-ltr>{{ $order->reference }}</x-ltr></a></dd>
                <dt>{{ __('Transfer reference') }}</dt><dd><x-ltr class="font-semibold">{{ $submission->reference }}</x-ltr></dd>
                <dt>{{ __('Amount claimed') }}</dt><dd>@if ($submission->claimed_amount_minor)<x-money :minor="$submission->claimed_amount_minor" />@else {{ __('Not stated') }}@endif</dd>
                <dt>{{ __('Submitted on') }}</dt><dd>{{ $submission->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</dd>
                <dt>{{ __('Order total') }}</dt><dd><x-money :minor="$order->total_minor" /></dd>
                <dt>{{ __('Already verified') }}</dt><dd><x-money :minor="$order->paid_minor" /></dd>
                <dt>{{ __('Order balance') }}</dt><dd class="font-semibold"><x-money :minor="$order->balanceMinor()" /></dd>
            </dl>
            @if ($submission->receipt_path)
                <div class="mt-4">
                    <a class="btn btn-secondary" href="{{ route('staff.receipts.show', $submission) }}" target="_blank" rel="noopener">{{ __('Open receipt') }}</a>
                    @if (str_starts_with((string) $submission->receipt_mime, 'image/'))<img src="{{ route('staff.receipts.show', $submission) }}" alt="{{ __('Receipt uploaded by the pharmacy') }}" class="mt-3 max-h-96 rounded-lg border border-line">@endif
                </div>
            @else
                <p class="mt-4 text-sm text-slate-600">{{ __('No receipt was attached.') }}</p>
            @endif
            @if ($submission->status !== 'submitted')
                <dl class="dl mt-4 border-t border-line pt-4">
                    <dt>{{ __('Reviewed by') }}</dt><dd>{{ $submission->reviewer?->name }} · {{ $submission->reviewed_at?->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</dd>
                    @if ($submission->payment)<dt>{{ __('Posted payment') }}</dt><dd><x-money :minor="$submission->payment->amount_minor" /> · <x-ltr>{{ $submission->payment->reference }}</x-ltr></dd>@endif
                    @if ($submission->review_message)<dt>{{ __('Message to the pharmacy') }}</dt><dd>{{ $submission->review_message }}</dd>@endif
                </dl>
            @endif
        </section>
        @if ($submission->status === 'submitted' && $canManage)
            <div class="space-y-5">
                <form method="POST" action="{{ route('staff.transfers.review', $submission) }}" class="card card-body space-y-3" data-confirm="{{ __('Post this payment? Only confirm after you have seen the money in the bank account.') }}" data-confirm-tone="primary" data-confirm-label="{{ __('Post payment') }}" novalidate>
                    @csrf<input type="hidden" name="decision" value="accept">
                    <h2 class="card-title">{{ __('Accept: funds received') }}</h2>
                    <x-field name="amount" :label="__('Amount received')" required ltr inputmode="decimal" id="accept-amount" fresh :bag="$decision === 'reject' ? 'none' : 'default'" :value="$decision === 'accept' ? old('amount') : ($submission->claimed_amount_minor ? Money::toDecimal($submission->claimed_amount_minor) : '')" :hint="__('The amount that actually reached the account. It may differ from the claim; a smaller amount is recorded as a partial payment.')" />
                    <x-field name="reference" :label="__('Bank reference')" required ltr id="accept-reference" fresh :bag="$decision === 'reject' ? 'none' : 'default'" :value="$decision === 'accept' ? old('reference') : $submission->reference" :hint="__('As shown on the bank statement. The same reference cannot be posted twice.')" />
                    <x-field name="received_on" type="date" :label="__('Date received')" required id="accept-date" fresh :value="$decision === 'accept' ? old('received_on') : now(config('sendian.timezone'))->toDateString()" />
                    <x-field name="message" :label="__('Message to the pharmacy')" id="accept-message" fresh :bag="$decision === 'reject' ? 'none' : 'default'" :value="$decision === 'accept' ? old('message') : ''" />
                    <button class="btn btn-primary">{{ __('Accept and post payment') }}</button>
                </form>
                <form method="POST" action="{{ route('staff.transfers.review', $submission) }}" class="card card-body space-y-3" data-confirm="{{ __('Reject this submission? The pharmacy sees your explanation and can send corrected details.') }}" data-confirm-label="{{ __('Reject') }}" novalidate>
                    @csrf<input type="hidden" name="decision" value="reject">
                    <h2 class="card-title">{{ __('Reject: funds not found or details wrong') }}</h2>
                    <x-field name="message" as="textarea" :label="__('Explanation shown to the pharmacy')" required id="reject-message" fresh :bag="$decision === 'accept' ? 'none' : 'default'" :value="$decision === 'reject' ? old('message') : ''" />
                    <button class="btn btn-danger-outline">{{ __('Reject submission') }}</button>
                </form>
            </div>
        @endif
    </div>
</x-layouts.staff>
