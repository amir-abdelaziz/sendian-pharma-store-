<x-layouts.auth :title="__('Reset your password')">
    <x-slot:intro>{{ __('Enter your email address and we will send you a link to choose a new password.') }}</x-slot:intro>
    <form method="POST" action="{{ route('password.email') }}" class="card card-body space-y-4" novalidate>
        @csrf
        <x-field name="email" type="email" :label="__('Email address')" required autocomplete="username" ltr />
        <button class="btn btn-primary w-full">{{ __('Send reset link') }}</button>
        <p class="text-center text-sm"><a class="link" href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
    </form>
</x-layouts.auth>
