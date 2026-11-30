<x-layouts.pharmacy :title="__('Profile')">
    <x-page-header :title="__('Profile and delivery details')" :subtitle="__('These details are used for your deliveries and printed on your invoices.')" />
    <form method="POST" action="{{ route('pharmacy.profile.update') }}" enctype="multipart/form-data" class="card card-body max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <dl class="dl rounded-lg bg-navy-50 p-3">
            <dt>{{ __('Pharmacy name') }}</dt><dd>{{ $pharmacy->name }}</dd>
            <dt>{{ __('Email address') }}</dt><dd><x-ltr>{{ $user->email }}</x-ltr></dd>
        </dl>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="contact_name" :label="__('Contact person')" :value="$pharmacy->contact_name" required autocomplete="name" />
            <x-field name="phone" type="tel" :label="__('Phone number')" :value="$pharmacy->phone" required ltr autocomplete="tel" />
            <x-field name="address_line" :label="__('Delivery address')" :value="$pharmacy->address_line" required class="sm:col-span-2" />
            <x-field name="city" :label="__('City')" :value="$pharmacy->city" required />
            <x-field name="area" :label="__('Area / district')" :value="$pharmacy->area" />
            <x-field name="delivery_notes" :label="__('Delivery notes')" :value="$pharmacy->delivery_notes" as="textarea" class="sm:col-span-2" />
            <div class="sm:col-span-2 flex flex-wrap items-end gap-4">
                @if ($pharmacy->logo_path)
                    <img src="{{ route('pharmacy.logo') }}?v={{ $pharmacy->updated_at->timestamp }}" alt="{{ __('Current logo of :name', ['name' => $pharmacy->name]) }}" class="size-16 rounded-lg border border-line object-contain">
                @endif
                <x-field name="logo" as="file" :label="__('Pharmacy logo')" accept=".jpg,.jpeg,.png" class="min-w-0 flex-1" />
            </div>
        </div>
        <button class="btn btn-primary">{{ __('Save details') }}</button>
    </form>
</x-layouts.pharmacy>
