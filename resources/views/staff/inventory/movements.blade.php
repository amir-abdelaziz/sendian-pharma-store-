<x-layouts.staff :title="__('Stock movements')">
    <x-page-header :title="__('Stock movements')" :subtitle="__('Every change to stock, with who did it and why.')" :back="route('staff.inventory.index')" :back-label="__('Stock batches')" />
    <x-date-filter :from="$filters['from'] ?? null" :to="$filters['to'] ?? null">
        <div class="min-w-40 flex-1"><label for="q" class="field-label">{{ __('Product or barcode') }}</label><input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="input"></div>
        <div><label for="type" class="field-label">{{ __('Type') }}</label><select id="type" name="type" class="input"><option value="">{{ __('All') }}</option>@foreach (\App\Enums\MovementType::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['type'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
    </x-date-filter>
    <x-movement-table :movements="$movements" />
    <div class="mt-4">{{ $movements->links() }}</div>
</x-layouts.staff>
