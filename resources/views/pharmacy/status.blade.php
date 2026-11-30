@php
    use App\Enums\DocumentStatus;
    use App\Enums\PharmacyStatus;
    $messages = [
        'pending_review' => __('We received your application. Our team is reviewing your documents — you will get an email when there is a decision.'),
        'changes_requested' => __('We need you to replace one or more documents before we can approve your account. See the requests below.'),
        'active' => __('Your account is approved. You can browse trade prices and place orders.'),
        'suspended' => __('Your account is suspended. You can still see your past orders, invoices and statement, but you cannot place new orders.'),
        'blocked' => __('Your account is blocked. You can still see your past records. Contact us if you think this is a mistake.'),
    ];
@endphp
<x-layouts.pharmacy :title="__('Account status')">
    <x-page-header :title="__('Account status')" :subtitle="$pharmacy->name" />
    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <section class="card card-body" aria-labelledby="status-heading">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 id="status-heading" class="card-title">{{ __('Application status') }}</h2>
                    <x-status :value="$pharmacy->status" />
                </div>
                <p class="mt-3 text-sm text-slate-700">{{ $messages[$pharmacy->status->value] }}</p>
                @if ($pharmacy->status_message)
                    <div class="alert alert-info mt-4"><div><p class="font-semibold">{{ __('Message from our team') }}</p><p class="mt-1 whitespace-pre-line">{{ $pharmacy->status_message }}</p></div></div>
                @endif
                @unless (auth()->user()->hasVerifiedEmail())
                    <div class="alert alert-warn mt-4">
                        <div>
                            <p class="font-semibold">{{ __('Your email address is not verified yet') }}</p>
                            <p class="mt-1">{{ __('Open the link we sent to :email. Ordering stays locked until your email is verified.', ['email' => auth()->user()->email]) }}</p>
                            <form method="POST" action="{{ route('verification.send') }}" class="mt-2">@csrf<button class="btn btn-sm btn-secondary">{{ __('Send the link again') }}</button></form>
                        </div>
                    </div>
                @endunless
                @if (auth()->user()->canShop())
                    <a href="{{ route('pharmacy.catalog') }}" class="btn btn-primary mt-4">{{ __('Browse the catalog') }}</a>
                @endif
            </section>

            <section class="card card-body" aria-labelledby="docs-heading">
                <h2 id="docs-heading" class="card-title">{{ __('Your documents') }}</h2>
                <ul class="mt-4 divide-y divide-line">
                    @foreach ($documentTypes as $type)
                        @php($doc = $documents[$type->value] ?? null)
                        <li class="py-4 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="font-medium text-navy-900">{{ $type->label() }}</p>
                                    @if ($doc)
                                        <p class="text-sm text-slate-600">{{ __('Version :n, uploaded :date', ['n' => $doc->version, 'date' => $doc->created_at->translatedFormat('j M Y')]) }}</p>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($doc)
                                        <x-status :value="$doc->status" />
                                        <a class="btn btn-sm btn-secondary" href="{{ route('pharmacy.documents.show', $doc) }}" target="_blank" rel="noopener">{{ __('View') }}<span class="sr-only"> — {{ $type->label() }}</span></a>
                                    @endif
                                </div>
                            </div>
                            @if ($doc && $doc->status === DocumentStatus::ReplacementRequested && $pharmacy->status === PharmacyStatus::ChangesRequested)
                                <div class="mt-3 rounded-lg border border-sky-200 bg-sky-50 p-3">
                                    @if ($doc->request_note)<p class="text-sm text-sky-900"><span class="font-semibold">{{ __('What we need:') }}</span> {{ $doc->request_note }}</p>@endif
                                    <form method="POST" action="{{ route('pharmacy.documents.upload', $type->value) }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-3" novalidate>
                                        @csrf
                                        <div class="min-w-0 flex-1">
                                            <label class="field-label" for="replace-{{ $type->value }}">{{ __('Replacement file for: :doc', ['doc' => $type->label()]) }}</label>
                                            <input id="replace-{{ $type->value }}" type="file" name="file" class="input-file" accept=".pdf,.jpg,.jpeg,.png" required @error('file') aria-invalid="true" aria-describedby="replace-{{ $type->value }}-error" @enderror>
                                            @error('file')<p id="replace-{{ $type->value }}-error" class="field-error">{{ $message }}</p>@enderror
                                        </div>
                                        <button class="btn btn-primary">{{ __('Upload replacement') }}</button>
                                    </form>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
        <aside class="space-y-5">
            <section class="card card-body" aria-labelledby="history-heading">
                <h2 id="history-heading" class="card-title">{{ __('History') }}</h2>
                <ol class="mt-3 space-y-3 text-sm">
                    @foreach ($history as $change)
                        <li class="border-s-2 border-navy-200 ps-3">
                            <p class="font-medium">{{ $change->to_status->label() }}</p>
                            <p class="text-slate-600"><time datetime="{{ $change->created_at->toIso8601String() }}">{{ $change->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</time></p>
                            @if ($change->reason)<p class="mt-1 text-slate-700">{{ $change->reason }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
            <section class="card card-body">
                <h2 class="card-title">{{ __('Your records') }}</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    <li><a class="link" href="{{ route('pharmacy.orders.index') }}">{{ __('Orders') }}</a></li>
                    <li><a class="link" href="{{ route('pharmacy.invoices.index') }}">{{ __('Invoices') }}</a></li>
                    <li><a class="link" href="{{ route('pharmacy.statement') }}">{{ __('Account statement') }}</a></li>
                </ul>
            </section>
        </aside>
    </div>
</x-layouts.pharmacy>
