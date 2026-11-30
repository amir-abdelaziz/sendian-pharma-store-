<x-layouts.staff :title="__('Receive stock')">
    <x-page-header :title="__('Receive stock')" :back="route('staff.inventory.index')" :back-label="__('Stock batches')" />
    <form method="POST" action="{{ route('staff.inventory.store') }}" class="card card-body max-w-2xl space-y-4" novalidate>
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="barcode" :label="__('Barcode')" :value="$product?->barcode" required ltr :hint="$product ? $product->name : __('Scan or type the product barcode.')" class="sm:col-span-2" />
            <x-field name="batch_number" :label="__('Batch number')" required ltr />
            <x-field name="expiry_date" type="date" :label="__('Expiry date')" required />
            <x-field name="quantity" type="number" :label="__('Quantity')" required min="1" inputmode="numeric" ltr />
            <x-field name="location" :label="__('Storage location')" />
            <x-field name="reason" :label="__('Note')" class="sm:col-span-2" :placeholder="__('Supplier delivery, purchase reference…')" />
        </div>
        <p class="text-sm text-slate-600">{{ __('Receiving into an existing batch number adds to it; the expiry date must match.') }}</p>
        <button class="btn btn-primary">{{ __('Receive stock') }}</button>
    </form>
</x-layouts.staff>
