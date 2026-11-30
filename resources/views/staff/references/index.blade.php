@php($titles = ['categories' => __('Categories'), 'manufacturers' => __('Manufacturers'), 'agents' => __('Agents')])
<x-layouts.staff :title="$titles[$type]">
    <x-page-header :title="$titles[$type]" :subtitle="__('Reusable records used by products and the Excel import.')" />
    <div class="grid gap-5 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <form method="GET" class="mb-4 flex flex-wrap items-end gap-2" role="search">
                <div class="min-w-48 flex-1"><label for="q" class="field-label">{{ __('Search') }}</label><input id="q" name="q" type="search" value="{{ request('q') }}" class="input"></div>
                <button class="btn btn-secondary">{{ __('Search') }}</button>
            </form>
            @if ($records->isEmpty())
                <x-empty :title="__('Nothing here yet')" />
            @else
                <ul class="card divide-y divide-line">
                    @foreach ($records as $record)
                        <li class="px-4 py-3">
                            <form method="POST" action="{{ route('staff.references.update', [$type, $record->id]) }}" class="flex flex-wrap items-end gap-3">
                                @csrf @method('PUT')
                                <div class="min-w-40 flex-1"><label class="sr-only" for="name-{{ $record->id }}">{{ __('Name') }}</label><input id="name-{{ $record->id }}" name="name" value="{{ $record->name }}" class="input" required maxlength="150"></div>
                                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="checkbox" @checked($record->is_active)> {{ __('Active') }}</label>
                                <span class="text-sm text-slate-600">{{ trans_choice('{0} no products|{1} one product|[2,*] :count products', $record->products_count, ['count' => $record->products_count]) }}</span>
                                <button class="btn btn-sm btn-secondary">{{ __('Save') }}<span class="sr-only"> {{ $record->name }}</span></button>
                            </form>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4">{{ $records->links() }}</div>
            @endif
        </div>
        <form method="POST" action="{{ route('staff.references.store', $type) }}" class="card card-body h-fit space-y-3" novalidate>
            @csrf
            <h2 class="card-title">{{ __('Add new') }}</h2>
            <x-field name="name" :label="__('Name')" required id="new-name" />
            <button class="btn btn-primary">{{ __('Add') }}</button>
        </form>
    </div>
</x-layouts.staff>
