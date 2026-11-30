<x-layouts.staff :title="__('Receivables')">
    <x-page-header :title="__('Receivables')" :subtitle="__('What each pharmacy has been invoiced, has paid, still owes, and holds as unapplied credit.')">
        @can('exports.finance')<a href="{{ route('staff.exports.index') }}" class="btn btn-secondary">{{ __('Exports') }}</a>@endcan
    </x-page-header>
    <div class="mb-5"><x-balance-cards :balances="$totals" /></div>
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2" role="search">
        <div class="min-w-40 flex-1"><label for="q" class="field-label">{{ __('Pharmacy') }}</label><input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="input"></div>
        <div><label for="only" class="field-label">{{ __('Show') }}</label><select id="only" name="only" class="input"><option value="">{{ __('All') }}</option><option value="owing" @selected(($filters['only'] ?? '') === 'owing')>{{ __('With outstanding balance') }}</option><option value="credit" @selected(($filters['only'] ?? '') === 'credit')>{{ __('With unapplied credit') }}</option></select></div>
        <button class="btn btn-secondary">{{ __('Filter') }}</button>
    </form>
    @if ($pharmacies->isEmpty())
        <x-empty :title="__('No pharmacies match these filters')" />
    @else
        <div class="table-wrap" role="region" aria-label="{{ __('Receivables by pharmacy') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">{{ __('Pharmacy') }}</th><th scope="col" class="num">{{ __('Invoiced') }}</th><th scope="col" class="num">{{ __('Paid') }}</th><th scope="col" class="num">{{ __('Credit notes') }}</th><th scope="col" class="num">{{ __('Refunds') }}</th><th scope="col" class="num">{{ __('Outstanding') }}</th><th scope="col" class="num">{{ __('Unapplied credit') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                <tbody>
                    @foreach ($pharmacies as $p)
                        <tr>
                            <th scope="row" class="px-3 py-2.5 text-start font-semibold">{{ $p->name }}</th>
                            <td class="num"><x-money :minor="$p->invoiced_minor" /></td><td class="num"><x-money :minor="$p->paid_minor" /></td><td class="num"><x-money :minor="$p->credited_minor" /></td><td class="num"><x-money :minor="$p->refunded_minor" /></td>
                            <td class="num font-semibold {{ $p->outstanding_minor > 0 ? 'text-rose-800' : '' }}"><x-money :minor="$p->outstanding_minor" /></td>
                            <td class="num font-semibold {{ $p->unapplied_minor > 0 ? 'text-sky-800' : '' }}"><x-money :minor="$p->unapplied_minor" /></td>
                            <td><a class="btn btn-sm btn-secondary" href="{{ route('staff.receivables.show', $p->id) }}">{{ __('Statement') }}<span class="sr-only"> {{ $p->name }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $pharmacies->links() }}</div>
    @endif
</x-layouts.staff>
