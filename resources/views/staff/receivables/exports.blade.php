<x-layouts.staff :title="__('Exports')">
    <x-page-header :title="__('Exports')" :subtitle="__('Period exports are calculated from the same records as statements and dashboards. Every download is recorded in the audit history.')" />
    <form method="GET" action="{{ route('staff.exports.download') }}" class="card card-body max-w-2xl space-y-4" novalidate>
        <x-field name="report" as="select" :label="__('Report')" required :options="['invoices' => __('Invoices'), 'payments' => __('Payments received'), 'balances' => __('Balances by pharmacy'), 'statement' => __('Account statement (choose a pharmacy)'), 'orders' => __('Orders')]" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="pharmacy_id" as="select" :label="__('Pharmacy')" :placeholder="__('All pharmacies')" :options="$pharmacies->pluck('name', 'id')" />
            <x-field name="payment_status" as="select" :label="__('Payment status')" :placeholder="__('All')" :options="['paid' => __('Fully paid'), 'unpaid' => __('With outstanding balance')]" />
            <x-field name="from" type="date" :label="__('From')" />
            <x-field name="to" type="date" :label="__('To')" />
        </div>
        <fieldset><legend class="field-label">{{ __('Format') }}</legend>
            <label class="me-4 inline-flex items-center gap-2 text-sm"><input type="radio" name="format" value="xlsx" checked class="size-4 accent-emerald-700"> XLSX</label>
            <label class="inline-flex items-center gap-2 text-sm"><input type="radio" name="format" value="csv" class="size-4 accent-emerald-700"> CSV</label>
        </fieldset>
        <button class="btn btn-primary">{{ __('Download') }}</button>
    </form>
</x-layouts.staff>
