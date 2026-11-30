<x-layouts.auth :title="__('Verify your email address')">
    <div class="card card-body space-y-4">
        <p class="text-sm text-slate-700">{{ __('We sent a verification link to :email. Open it to confirm your address. Ordering stays locked until your email is verified.', ['email' => auth()->user()->email]) }}</p>
        <form method="POST" action="{{ route('verification.send') }}">@csrf<button class="btn btn-primary">{{ __('Send the link again') }}</button></form>
        <p class="text-sm"><a class="link" href="{{ route('pharmacy.status') }}">{{ __('Go to my application status') }}</a></p>
    </div>
</x-layouts.auth>
