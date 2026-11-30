<x-layouts.auth :title="__('Register a pharmacy')" wide>
    <x-slot:intro>{{ __('Fill in your details and upload the four required documents. Your application is reviewed before ordering is enabled.') }}</x-slot:intro>
    <form method="POST" action="{{ route('register') }}" enctype="multipart/form-data" class="space-y-5" novalidate>
        @csrf
        <fieldset class="card card-body">
            <legend class="card-title float-start mb-4 w-full">{{ __('Sign-in details') }}</legend>
            <div class="clear-both grid gap-4 sm:grid-cols-2">
                <x-field name="email" type="email" :label="__('Email address')" required autocomplete="email" ltr class="sm:col-span-2" :hint="__('We will send a verification link to this address.')" />
                <x-field name="password" type="password" :label="__('Password')" required autocomplete="new-password" ltr :hint="__('At least 10 characters, with letters and numbers.')" />
                <x-field name="password_confirmation" type="password" :label="__('Confirm password')" required autocomplete="new-password" ltr />
            </div>
        </fieldset>
        <fieldset class="card card-body">
            <legend class="card-title float-start mb-4 w-full">{{ __('Pharmacy and delivery details') }}</legend>
            <div class="clear-both grid gap-4 sm:grid-cols-2">
                <x-field name="pharmacy_name" :label="__('Pharmacy name')" required autocomplete="organization" />
                <x-field name="contact_name" :label="__('Contact person')" required autocomplete="name" />
                <x-field name="phone" type="tel" :label="__('Phone number')" required autocomplete="tel" ltr inputmode="tel" />
                <x-field name="city" :label="__('City')" required autocomplete="address-level2" />
                <x-field name="address_line" :label="__('Delivery address')" required autocomplete="street-address" class="sm:col-span-2" />
                <x-field name="area" :label="__('Area / district')" />
                <x-field name="delivery_notes" :label="__('Delivery notes')" as="textarea" rows="2" :hint="__('Opening hours, landmarks, receiving contact.')" />
                <x-field name="logo" as="file" :label="__('Pharmacy logo')" accept=".jpg,.jpeg,.png" class="sm:col-span-2" :hint="__('JPG or PNG, up to :size MB.', ['size' => round(config('sendian.uploads.logo_max_kb') / 1024, 1)])" />
            </div>
        </fieldset>
        <fieldset class="card card-body">
            <legend class="card-title float-start mb-1 w-full">{{ __('Required documents') }}</legend>
            <p class="clear-both mb-4 text-sm text-slate-600">{{ __('PDF, JPG or PNG, up to :size MB each. Documents are stored privately and seen only by our review team.', ['size' => round(config('sendian.uploads.document_max_kb') / 1024, 1)]) }}</p>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($documentTypes as $type)
                    <x-field :name="'documents['.$type->value.']'" as="file" :label="$type->label()" required accept=".pdf,.jpg,.jpeg,.png" />
                @endforeach
            </div>
            @if ($errors->any())
                <p class="mt-3 text-sm text-slate-600">{{ __('For your security, browsers clear selected files when a form is sent back. Please choose the files again.') }}</p>
            @endif
        </fieldset>
        <div class="flex flex-wrap items-center gap-3">
            <button class="btn btn-primary">{{ __('Submit application') }}</button>
            <a class="link text-sm" href="{{ route('login') }}">{{ __('I already have an account') }}</a>
        </div>
    </form>
</x-layouts.auth>
