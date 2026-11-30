@php
    use App\Enums\PharmacyStatus;
    $canReview = auth()->user()->hasPermission('pharmacies.review');
    $allowed = $pharmacy->status->allowedTransitions();
    $owner = $pharmacy->users->first();
@endphp
<x-layouts.staff :title="$pharmacy->name">
    <x-page-header :title="$pharmacy->name" :back="route('staff.pharmacies.index')" :back-label="__('All pharmacies')">
        <x-status :value="$pharmacy->status" />
        @if (auth()->user()->hasPermission('payments.view'))<a class="btn btn-secondary" href="{{ route('staff.receivables.show', $pharmacy) }}">{{ __('Account statement') }}</a>@endif
    </x-page-header>
    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <section class="card card-body" aria-labelledby="details-heading">
                <h2 id="details-heading" class="card-title mb-3">{{ __('Pharmacy and delivery details') }}</h2>
                <div class="flex flex-wrap gap-4">
                    @if ($pharmacy->logo_path)<img src="{{ route('staff.pharmacies.logo', $pharmacy) }}" alt="{{ __('Logo of :name', ['name' => $pharmacy->name]) }}" class="size-20 rounded-lg border border-line object-contain">@endif
                    <dl class="dl min-w-0 flex-1">
                        <dt>{{ __('Contact person') }}</dt><dd>{{ $pharmacy->contact_name }}</dd>
                        <dt>{{ __('Phone number') }}</dt><dd><x-ltr>{{ $pharmacy->phone }}</x-ltr></dd>
                        <dt>{{ __('Email address') }}</dt><dd><x-ltr>{{ $owner?->email }}</x-ltr> @if ($owner?->email_verified_at)<x-badge tone="emerald">{{ __('Verified') }}</x-badge>@else<x-badge tone="amber">{{ __('Email not verified') }}</x-badge>@endif</dd>
                        <dt>{{ __('Delivery address') }}</dt><dd>{{ $pharmacy->address_line }}, {{ $pharmacy->area ? $pharmacy->area.', ' : '' }}{{ $pharmacy->city }}</dd>
                        @if ($pharmacy->delivery_notes)<dt>{{ __('Delivery notes') }}</dt><dd>{{ $pharmacy->delivery_notes }}</dd>@endif
                        @if ($pharmacy->status_message)<dt>{{ __('Message shown to the pharmacy') }}</dt><dd>{{ $pharmacy->status_message }}</dd>@endif
                    </dl>
                </div>
            </section>

            <section class="card card-body" aria-labelledby="docs-heading">
                <h2 id="docs-heading" class="card-title mb-3">{{ __('Documents') }}</h2>
                @if (! $canReview)
                    <p class="text-sm text-slate-600">{{ __('Documents are visible to pharmacy reviewers only.') }}</p>
                @else
                <ul class="divide-y divide-line">
                    @foreach ($documentTypes as $type)
                        @php($doc = $current[$type->value] ?? null)
                        @php($versions = $pharmacy->documents->where('type', $type)->sortByDesc('version'))
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-medium text-navy-900">{{ $type->label() }}</p>
                                @if ($doc)<div class="flex items-center gap-2"><x-status :value="$doc->status" /><a class="btn btn-sm btn-secondary" href="{{ route('staff.documents.show', $doc) }}" target="_blank" rel="noopener">{{ __('Open') }}<span class="sr-only"> {{ $type->label() }}</span></a></div>@endif
                            </div>
                            @if ($doc)<p class="text-sm text-slate-600">{{ __('Version :n, uploaded :date', ['n' => $doc->version, 'date' => $doc->created_at->translatedFormat('j M Y')]) }} · {{ $doc->original_name }} · <x-ltr>{{ number_format($doc->size / 1024) }} KB</x-ltr></p>@endif
                            @if ($doc?->request_note && $doc->status === \App\Enums\DocumentStatus::ReplacementRequested)<p class="mt-1 text-sm text-sky-900">{{ __('Requested') }}: {{ $doc->request_note }}</p>@endif
                            @if ($versions->count() > 1)
                                <details class="mt-2 text-sm"><summary class="cursor-pointer font-medium text-navy-700">{{ __('Version history (:n)', ['n' => $versions->count()]) }}</summary>
                                    <ul class="mt-2 space-y-1 ps-4">
                                        @foreach ($versions as $v)
                                            <li>{{ __('Version :n', ['n' => $v->version]) }} · {{ $v->created_at->translatedFormat('j M Y, H:i') }} · {{ $v->status->label() }} · <a class="link" href="{{ route('staff.documents.show', $v) }}" target="_blank" rel="noopener">{{ __('Open') }}</a></li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @endif
            </section>

            @if ($orders->isNotEmpty())
                <section aria-labelledby="orders-heading">
                    <h2 id="orders-heading" class="card-title mb-2">{{ __('Recent orders') }}</h2>
                    <ul class="card divide-y divide-line text-sm">
                        @foreach ($orders as $order)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"><a class="link" href="{{ route('staff.orders.show', $order) }}"><x-ltr>{{ $order->reference }}</x-ltr></a><span class="flex items-center gap-2"><x-status :value="$order->fulfillment_status" /><x-money :minor="$order->total_minor" :currency="$order->currency" /></span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card card-body" aria-labelledby="history-heading">
                <h2 id="history-heading" class="card-title mb-3">{{ __('Status history') }}</h2>
                <ol class="space-y-3 text-sm">
                    @foreach ($pharmacy->statusChanges->sortByDesc('id') as $change)
                        <li class="border-s-2 border-navy-200 ps-3">
                            <p class="font-medium">@if ($change->from_status){{ $change->from_status->label() }} → @endif{{ $change->to_status->label() }}</p>
                            <p class="text-slate-600">{{ $change->actor?->name ?? __('System') }} · <time datetime="{{ $change->created_at->toIso8601String() }}">{{ $change->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</time></p>
                            @if ($change->reason)<p class="mt-1"><span class="font-medium">{{ __('Shown to the pharmacy') }}:</span> {{ $change->reason }}</p>@endif
                            @if ($change->internal_note)<p class="mt-1 rounded bg-amber-50 px-2 py-1 text-amber-900"><span class="font-medium">{{ __('Internal') }}:</span> {{ $change->internal_note }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="space-y-5">
            @if ($canReview)
                <section class="card card-body" aria-labelledby="decision-heading">
                    <h2 id="decision-heading" class="card-title mb-3">{{ __('Review decision') }}</h2>
                    @if (in_array(PharmacyStatus::Active, $allowed, true))
                        <form method="POST" action="{{ route('staff.pharmacies.transition', $pharmacy) }}" class="mb-4" data-confirm="{{ $pharmacy->status === PharmacyStatus::PendingReview || $pharmacy->status === PharmacyStatus::ChangesRequested ? __('Approve :name? The pharmacy will be able to order once its email is verified.', ['name' => $pharmacy->name]) : __('Reinstate :name?', ['name' => $pharmacy->name]) }}" data-confirm-tone="primary" data-confirm-label="{{ __('Yes, continue') }}">
                            @csrf<input type="hidden" name="to" value="active">
                            <button class="btn btn-primary w-full">{{ in_array($pharmacy->status, [PharmacyStatus::Suspended, PharmacyStatus::Blocked], true) ? __('Reinstate account') : __('Approve account') }}</button>
                        </form>
                    @endif
                    @if (in_array(PharmacyStatus::ChangesRequested, $allowed, true) || $pharmacy->status === PharmacyStatus::ChangesRequested)
                        <details class="mb-4 rounded-lg border border-line p-3" @if ($errors->hasAny(['documents', 'message'])) open @endif>
                            <summary class="cursor-pointer font-semibold text-navy-900">{{ __('Request a document replacement') }}</summary>
                            <form method="POST" action="{{ route('staff.pharmacies.request-changes', $pharmacy) }}" class="mt-3 space-y-3" novalidate>
                                @csrf
                                <fieldset>
                                    <legend class="field-label">{{ __('Documents to replace') }}</legend>
                                    @foreach ($documentTypes as $type)
                                        <div class="mb-2">
                                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="documents[]" value="{{ $type->value }}" class="checkbox" @checked(in_array($type->value, old('documents', []), true))> {{ $type->label() }}</label>
                                            <label class="sr-only" for="note-{{ $type->value }}">{{ __('What is wrong with: :doc', ['doc' => $type->label()]) }}</label>
                                            <input id="note-{{ $type->value }}" type="text" name="notes[{{ $type->value }}]" value="{{ old('notes.'.$type->value) }}" class="input mt-1" maxlength="500" placeholder="{{ __('What is wrong with this document? (shown to the pharmacy)') }}">
                                        </div>
                                    @endforeach
                                    @error('documents')<p class="field-error">{{ $message }}</p>@enderror
                                </fieldset>
                                <x-field name="message" as="textarea" :label="__('Message to the pharmacy')" required />
                                <x-field name="internal_note" as="textarea" :label="__('Internal note')" rows="2" :hint="__('Never shown to the pharmacy.')" id="rc-internal" />
                                <button class="btn btn-navy w-full">{{ __('Send request') }}</button>
                            </form>
                        </details>
                    @endif
                    @foreach ([[PharmacyStatus::Suspended, __('Suspend account'), __('Suspend :name? The pharmacy will immediately lose the ability to order.')], [PharmacyStatus::Blocked, __('Block account'), __('Block :name? The pharmacy will immediately lose the ability to order.')]] as [$to, $label, $confirm])
                        @if (in_array($to, $allowed, true))
                            <details class="mb-3 rounded-lg border border-line p-3" @if (old('to') === $to->value) open @endif>
                                <summary class="cursor-pointer font-semibold text-rose-800">{{ $label }}</summary>
                                <form method="POST" action="{{ route('staff.pharmacies.transition', $pharmacy) }}" class="mt-3 space-y-3" data-confirm="{{ __($confirm, ['name' => $pharmacy->name]) }}" data-confirm-label="{{ $label }}" novalidate>
                                    @csrf<input type="hidden" name="to" value="{{ $to->value }}">
                                    <x-field name="reason" as="textarea" :label="__('Message to the pharmacy')" required id="reason-{{ $to->value }}" :value="old('to') === $to->value ? old('reason') : ''" />
                                    <x-field name="internal_note" as="textarea" :label="__('Internal note')" rows="2" id="in-{{ $to->value }}" :hint="__('Never shown to the pharmacy.')" />
                                    <button class="btn btn-danger w-full">{{ $label }}</button>
                                </form>
                            </details>
                        @endif
                    @endforeach
                </section>

                <section class="card card-body" aria-labelledby="notes-heading">
                    <h2 id="notes-heading" class="card-title mb-1">{{ __('Internal notes') }}</h2>
                    <p class="mb-3 text-sm text-slate-600">{{ __('Never shown to the pharmacy.') }}</p>
                    <form method="POST" action="{{ route('staff.pharmacies.note', $pharmacy) }}" class="space-y-2" novalidate>
                        @csrf
                        <x-field name="body" as="textarea" :label="__('Internal note')" required rows="2" />
                        <button class="btn btn-secondary">{{ __('Add note') }}</button>
                    </form>
                    <ul class="mt-4 space-y-3 text-sm">
                        @foreach ($pharmacy->notes->sortByDesc('id') as $note)
                            <li class="rounded-lg bg-amber-50 p-3"><p class="whitespace-pre-line text-amber-950">{{ $note->body }}</p><p class="mt-1 text-xs text-amber-900">{{ $note->author->name }} · {{ $note->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</p></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.staff>
