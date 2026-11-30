<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($title) ? $title.' — ' : '' }}{{ __('Sendian pharma store') }}</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 40'%3E%3Crect width='40' height='40' rx='10' fill='%231b2a47'/%3E%3Ccircle cx='20' cy='20' r='8' fill='%2310b981'/%3E%3C/svg%3E">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
    <a href="#main" class="skip-link">{{ __('Skip to content') }}</a>
    @if (config('sendian.show_demo_banner'))
        <p class="no-print bg-amber-100 px-3 py-1 text-center text-xs font-medium text-amber-900">{{ __('Demonstration environment — all data is fictional.') }}</p>
    @endif
    <div class="{{ $bodyClass ?? '' }}">
        {{ $slot }}
    </div>

    <dialog id="confirm-dialog" class="m-auto w-[min(92vw,26rem)] rounded-xl p-0 shadow-2xl" aria-labelledby="confirm-dialog-title">
        <form method="dialog" class="p-5">
            <h2 id="confirm-dialog-title" class="text-base font-semibold">{{ __('Please confirm') }}</h2>
            <p data-confirm-message class="mt-2 text-sm text-slate-700"></p>
            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <button value="cancel" class="btn btn-secondary" autofocus>{{ __('Go back') }}</button>
                <button value="ok" class="btn btn-danger" data-confirm-ok data-default="{{ __('Confirm') }}">{{ __('Confirm') }}</button>
            </div>
        </form>
    </dialog>
</body>
</html>
