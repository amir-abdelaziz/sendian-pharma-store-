<x-layouts.staff :title="__('Payment settings')">
    <x-page-header :title="__('Payment settings')" :subtitle="__('Choose which payment methods pharmacies can use for new orders. Existing orders keep the method and bank details they were placed with.')" />
    <div class="grid max-w-5xl gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('staff.settings.payment.update') }}" class="card card-body space-y-5 lg:col-span-2" data-confirm="{{ __('Save payment settings? Changes apply to new orders immediately and are recorded in the audit history.') }}" data-confirm-tone="primary" novalidate>
            @csrf @method('PUT')
            <fieldset class="space-y-3">
                <legend class="card-title mb-2">{{ __('Payment methods shown at checkout') }}</legend>
                <label class="flex items-start gap-3 rounded-lg border border-line p-3"><input type="hidden" name="bank_transfer_enabled" value="0"><input type="checkbox" name="bank_transfer_enabled" value="1" class="checkbox mt-0.5" @checked(old('bank_transfer_enabled', $payment['bank_transfer_enabled'])) @error('bank_transfer_enabled') aria-invalid="true" aria-describedby="bt-error" @enderror><span><span class="font-semibold text-navy-900">{{ __('Bank transfer') }}</span><span class="block text-sm text-slate-600">{{ __('Needs the beneficiary name, bank name and account number below.') }}</span></span></label>
                @error('bank_transfer_enabled')<p id="bt-error" class="field-error">{{ $message }}</p>@enderror
                <label class="flex items-start gap-3 rounded-lg border border-line p-3"><input type="hidden" name="cod_enabled" value="0"><input type="checkbox" name="cod_enabled" value="1" class="checkbox mt-0.5" @checked(old('cod_enabled', $payment['cod_enabled']))><span><span class="font-semibold text-navy-900">{{ __('Cash on delivery') }}</span><span class="block text-sm text-slate-600">{{ __('Orders can be dispatched before payment; cash is recorded by finance.') }}</span></span></label>
                <p class="text-sm text-slate-600">{{ __('If both are off, pharmacies keep their cart but cannot check out.') }}</p>
            </fieldset>
            <fieldset>
                <legend class="card-title mb-3">{{ __('Company bank details') }}</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="bank[beneficiary_name]" :label="__('Beneficiary name')" :value="$payment['bank']['beneficiary_name']" />
                    <x-field name="bank[bank_name]" :label="__('Bank name')" :value="$payment['bank']['bank_name']" />
                    <x-field name="bank[account_number]" :label="__('Account number')" :value="$payment['bank']['account_number']" ltr />
                    <x-field name="bank[iban]" :label="__('IBAN')" :value="$payment['bank']['iban']" ltr />
                    <x-field name="bank[swift]" :label="__('SWIFT / BIC')" :value="$payment['bank']['swift']" ltr />
                    <x-field name="bank[instructions]" as="textarea" :label="__('Payment instructions')" :value="$payment['bank']['instructions']" class="sm:col-span-2" :hint="__('Shown to the pharmacy with the bank details.')" />
                </div>
            </fieldset>
            <button class="btn btn-primary">{{ __('Save payment settings') }}</button>
        </form>
        <form method="POST" action="{{ route('staff.settings.catalog.update') }}" class="card card-body h-fit space-y-3">
            @csrf @method('PUT')
            <h2 class="card-title">{{ __('Catalog display') }}</h2>
            <label class="flex items-start gap-3"><input type="hidden" name="show_original_price" value="0"><input type="checkbox" name="show_original_price" value="1" class="checkbox mt-0.5" @checked($catalog['show_original_price'])><span><span class="font-medium text-navy-900">{{ __('Show the original price to pharmacies') }}</span><span class="block text-sm text-slate-600">{{ __('Displayed as a reference price next to the selling price. Off by default.') }}</span></span></label>
            <button class="btn btn-secondary">{{ __('Save') }}</button>
        </form>
    </div>
</x-layouts.staff>
