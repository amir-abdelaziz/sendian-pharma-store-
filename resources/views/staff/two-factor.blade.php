<x-layouts.staff :title="__('My security')">
    <x-page-header :title="__('Two-factor authentication')" :subtitle="__('Staff accounts must use an authenticator app in production.')" />
    <div class="max-w-2xl space-y-5">
        @if ($recoveryCodes)
            <section class="card card-body" aria-labelledby="codes-heading">
                <h2 id="codes-heading" class="card-title">{{ __('Recovery codes') }}</h2>
                <p class="mt-1 text-sm text-slate-700">{{ __('Store these codes somewhere safe. Each code works once if you lose your phone. They are shown only now.') }}</p>
                <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm" dir="ltr">@foreach ($recoveryCodes as $code)<li class="rounded bg-navy-50 px-3 py-2">{{ $code }}</li>@endforeach</ul>
            </section>
        @endif
        @if ($enabled)
            <section class="card card-body">
                <p class="flex items-center gap-2"><x-badge tone="emerald">{{ __('On') }}</x-badge> {{ __('Two-factor authentication is on for your account.') }}</p>
                @unless (config('sendian.staff.require_two_factor'))
                    <form method="POST" action="{{ route('staff.two-factor.disable') }}" class="mt-4 space-y-3" data-confirm="{{ __('Turn off two-factor authentication?') }}" novalidate>
                        @csrf @method('DELETE')
                        <x-field name="password" type="password" :label="__('Your password')" required ltr autocomplete="current-password" />
                        <button class="btn btn-danger-outline">{{ __('Turn off') }}</button>
                    </form>
                @endunless
            </section>
        @else
            <section class="card card-body">
                <ol class="list-decimal space-y-2 ps-5 text-sm text-slate-700">
                    <li>{{ __('Install an authenticator app (for example Google Authenticator or Microsoft Authenticator).') }}</li>
                    <li>{{ __('Scan this QR code, or type the setup key into the app.') }}</li>
                    <li>{{ __('Enter the 6-digit code the app shows.') }}</li>
                </ol>
                <div class="mt-4 flex flex-wrap items-center gap-4">
                    <div class="rounded-lg border border-line bg-white p-2" role="img" aria-label="{{ __('QR code for the authenticator app') }}">{!! $qr !!}</div>
                    <div class="text-sm"><p class="text-slate-600">{{ __('Setup key') }}</p><p class="mt-1 font-mono font-semibold break-all" dir="ltr" data-testid="totp-secret">{{ $secret }}</p></div>
                </div>
                <form method="POST" action="{{ route('staff.two-factor.enable') }}" class="mt-4 flex flex-wrap items-end gap-3" novalidate>
                    @csrf
                    <x-field name="code" :label="__('Verification code')" required ltr inputmode="numeric" autocomplete="one-time-code" />
                    <button class="btn btn-primary">{{ __('Turn on') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.staff>
