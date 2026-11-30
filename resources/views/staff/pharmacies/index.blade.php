<x-layouts.staff :title="__('Pharmacy accounts')">
    <x-page-header :title="__('Pharmacy accounts')" :subtitle="__('Review applications and manage account status.')" />
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2" role="search">
        <div class="min-w-48 flex-1"><label for="q" class="field-label">{{ __('Search name, phone, city or email') }}</label><input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="input"></div>
        <div><label for="status" class="field-label">{{ __('Status') }}</label>
            <select id="status" name="status" class="input"><option value="">{{ __('All') }}</option>@foreach (\App\Enums\PharmacyStatus::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <button class="btn btn-secondary">{{ __('Filter') }}</button>
        @if (array_filter($filters))<a href="{{ route('staff.pharmacies.index') }}" class="btn btn-ghost">{{ __('Clear') }}</a>@endif
    </form>
    @if ($pharmacies->isEmpty())
        <x-empty :title="__('No pharmacies match these filters')" />
    @else
        <div class="table-wrap" role="region" aria-label="{{ __('Pharmacy accounts') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">{{ __('Pharmacy') }}</th><th scope="col">{{ __('City') }}</th><th scope="col">{{ __('Phone number') }}</th><th scope="col">{{ __('Email address') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Registered') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                <tbody>
                    @foreach ($pharmacies as $pharmacy)
                        @php($owner = $pharmacy->users->first())
                        <tr>
                            <th scope="row" class="px-3 py-2.5 text-start font-semibold">{{ $pharmacy->name }}</th>
                            <td>{{ $pharmacy->city }}</td>
                            <td><x-ltr>{{ $pharmacy->phone }}</x-ltr></td>
                            <td><x-ltr>{{ $owner?->email }}</x-ltr> @if ($owner && ! $owner->email_verified_at)<x-badge tone="amber">{{ __('Email not verified') }}</x-badge>@endif</td>
                            <td><x-status :value="$pharmacy->status" /></td>
                            <td>{{ $pharmacy->created_at->translatedFormat('j M Y') }}</td>
                            <td><a class="btn btn-sm btn-secondary" href="{{ route('staff.pharmacies.show', $pharmacy) }}">{{ __('Review') }}<span class="sr-only"> {{ $pharmacy->name }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $pharmacies->links() }}</div>
    @endif
</x-layouts.staff>
