<x-layouts.auth :title="__('Choose a new password')">
    <form method="POST" action="{{ route('password.update') }}" class="card card-body space-y-4" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" type="email" :label="__('Email address')" :value="$email" required autocomplete="username" ltr />
        <x-field name="password" type="password" :label="__('New password')" required autocomplete="new-password" ltr :hint="__('At least 10 characters, with letters and numbers.')" />
        <x-field name="password_confirmation" type="password" :label="__('Confirm new password')" required autocomplete="new-password" ltr />
        <button class="btn btn-primary w-full">{{ __('Save new password') }}</button>
    </form>
</x-layouts.auth>
