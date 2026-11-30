<x-layouts.pharmacy :title="__('Account statement')">
    <x-page-header :title="__('Account statement')" :subtitle="$pharmacy->name">
        <button type="button" class="btn btn-secondary" onclick="window.print()">{{ __('Print / save as PDF') }}</button>
    </x-page-header>
    <div class="mb-5"><x-balance-cards :balances="$balances" /></div>
    <x-date-filter :from="$from" :to="$to" />
    <x-statement-table :lines="$lines" />
</x-layouts.pharmacy>
