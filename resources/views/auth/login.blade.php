<x-layouts.auth :title="__('Sign in')">
    <form method="POST" action="{{ route('login') }}" class="card card-body space-y-4" novalidate>
        @csrf
        <x-field name="email" type="email" :label="__('Email address')" required autocomplete="username" ltr autofocus />
        <x-field name="password" type="password" :label="__('Password')" required autocomplete="current-password" ltr />
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1" class="checkbox" @checked(old('remember'))> {{ __('Keep me signed in on this device') }}</label>
        <button class="btn btn-primary w-full">{{ __('Sign in') }}</button>
        <p class="text-center text-sm"><a class="link" href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a></p>
    </form>
    <p class="mt-4 text-center text-sm text-slate-600">{{ __('New pharmacy?') }} <a class="link" href="{{ route('register') }}">{{ __('Register a pharmacy') }}</a></p>
</x-layouts.auth>
