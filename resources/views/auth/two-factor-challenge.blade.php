<x-layouts.auth :title="__('Two-factor verification')">
    <x-slot:intro>{{ __('Enter the 6-digit code from your authenticator app, or one of your recovery codes.') }}</x-slot:intro>
    <form method="POST" action="{{ route('two-factor.challenge') }}" class="card card-body space-y-4" novalidate>
        @csrf
        <x-field name="code" :label="__('Verification code')" required autocomplete="one-time-code" inputmode="numeric" ltr autofocus />
        <button class="btn btn-primary w-full">{{ __('Verify') }}</button>
    </form>
</x-layouts.auth>
