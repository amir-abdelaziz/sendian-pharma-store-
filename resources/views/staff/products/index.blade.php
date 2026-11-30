<x-layouts.staff :title="__('Products')">
    <x-page-header :title="__('Products')">
        <a href="{{ route('staff.imports.index') }}" class="btn btn-secondary">{{ __('Excel import') }}</a>
        <a href="{{ route('staff.products.create') }}" class="btn btn-primary">{{ __('Add product') }}</a>
    </x-page-header>
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2" role="search">
        <div class="min-w-48 flex-1"><label for="q" class="field-label">{{ __('Search by name or barcode') }}</label><input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="input"></div>
        <div><label for="category" class="field-label">{{ __('Category') }}</label><select id="category" name="category" class="input"><option value="">{{ __('All') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(($filters['category'] ?? '') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div><label for="manufacturer" class="field-label">{{ __('Manufacturer') }}</label><select id="manufacturer" name="manufacturer" class="input"><option value="">{{ __('All') }}</option>@foreach ($manufacturers as $m)<option value="{{ $m->id }}" @selected(($filters['manufacturer'] ?? '') == $m->id)>{{ $m->name }}</option>@endforeach</select></div>
        <div><label for="state" class="field-label">{{ __('Publication') }}</label><select id="state" name="state" class="input"><option value="">{{ __('Active catalog') }}</option>@foreach (['published' => __('Published'), 'hidden' => __('Hidden'), 'archived' => __('Archived')] as $v => $l)<option value="{{ $v }}" @selected(($filters['state'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <button class="btn btn-secondary">{{ __('Filter') }}</button>
        @if (array_filter($filters))<a href="{{ route('staff.products.index') }}" class="btn btn-ghost">{{ __('Clear') }}</a>@endif
    </form>
    @if ($products->isEmpty())
        <x-empty :title="__('No products match these filters')"><a href="{{ route('staff.products.create') }}" class="btn btn-primary">{{ __('Add product') }}</a></x-empty>
    @else
        <div class="table-wrap" role="region" aria-label="{{ __('Products') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col"><span class="sr-only">{{ __('Photo') }}</span></th><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Barcode') }}</th><th scope="col">{{ __('Category') }}</th><th scope="col" class="num">{{ __('Original price') }}</th><th scope="col" class="num">{{ __('Selling price') }}</th><th scope="col" class="num">{{ __('Available') }}</th><th scope="col">{{ __('Publication') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr>
                            <td>@if ($product->primaryImage)<img src="{{ $product->primaryImage->url('sm') }}" alt="" class="size-10 rounded border border-line object-contain" width="40" height="40" loading="lazy">@else<span class="block size-10 rounded border border-dashed border-line"></span>@endif</td>
                            <th scope="row" class="px-3 py-2.5 text-start font-semibold">{{ $product->name }}<span class="block text-xs font-normal text-slate-600">{{ $product->manufacturer->name }} · {{ $product->unit }}</span></th>
                            <td><x-ltr>{{ $product->barcode }}</x-ltr></td>
                            <td>{{ $product->category->name }}</td>
                            <td class="num"><x-money :minor="$product->original_price_minor" /></td>
                            <td class="num font-semibold"><x-money :minor="$product->sale_price_minor" /></td>
                            <td class="num"><x-ltr>{{ (int) $product->available_quantity }}</x-ltr></td>
                            <td>@if ($product->archived_at)<x-badge tone="slate">{{ __('Archived') }}</x-badge>@elseif ($product->is_active)<x-badge tone="emerald">{{ __('Published') }}</x-badge>@else<x-badge tone="amber">{{ __('Hidden') }}</x-badge>@endif</td>
                            <td><a class="btn btn-sm btn-secondary" href="{{ route('staff.products.edit', $product) }}">{{ __('Edit') }}<span class="sr-only"> {{ $product->name }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $products->links() }}</div>
    @endif
</x-layouts.staff>
