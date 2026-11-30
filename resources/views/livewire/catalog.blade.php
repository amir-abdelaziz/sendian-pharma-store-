<div>
    <x-page-header :title="__('Catalog')" :subtitle="__('Trade prices for your pharmacy. Prices exclude tax.')" />
    <form class="card card-body mb-5" role="search" wire:submit.prevent aria-label="{{ __('Search and filter products') }}">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <div class="sm:col-span-2">
                <label for="catalog-search" class="field-label">{{ __('Search by name or barcode') }}</label>
                <input id="catalog-search" type="search" class="input" wire:model.live.debounce.350ms="search" placeholder="{{ __('Type a product name or scan a barcode') }}" autocomplete="off">
            </div>
            <div>
                <label for="f-category" class="field-label">{{ __('Category') }}</label>
                <select id="f-category" class="input" wire:model.live="category"><option value="">{{ __('All') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
            </div>
            <div>
                <label for="f-manufacturer" class="field-label">{{ __('Manufacturer') }}</label>
                <select id="f-manufacturer" class="input" wire:model.live="manufacturer"><option value="">{{ __('All') }}</option>@foreach ($manufacturers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select>
            </div>
            <div>
                <label for="f-agent" class="field-label">{{ __('Agent') }}</label>
                <select id="f-agent" class="input" wire:model.live="agent"><option value="">{{ __('All') }}</option>@foreach ($agents as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
            </div>
            <div>
                <label for="f-availability" class="field-label">{{ __('Availability') }}</label>
                <select id="f-availability" class="input" wire:model.live="availability"><option value="">{{ __('All') }}</option><option value="in">{{ __('In stock') }}</option><option value="out">{{ __('Out of stock') }}</option></select>
            </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
            <p class="text-slate-600" aria-live="polite">
                <span wire:loading.remove>{{ trans_choice('{0} No products found|{1} One product|[2,*] :count products', $products->total(), ['count' => $products->total()]) }}</span>
                <span wire:loading>{{ __('Loading…') }}</span>
            </p>
            @if ($search !== '' || $category !== '' || $manufacturer !== '' || $agent !== '' || $availability !== '')
                <button type="button" class="btn btn-sm btn-ghost" wire:click="clearFilters">{{ __('Clear filters') }}</button>
            @endif
        </div>
    </form>

    @if ($products->isEmpty())
        <x-empty :title="__('No products match your search')" :text="__('Check the spelling or barcode, or clear the filters.')">
            <button type="button" class="btn btn-secondary" wire:click="clearFilters">{{ __('Clear filters') }}</button>
        </x-empty>
    @else
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" aria-label="{{ __('Products') }}">
            @foreach ($products as $product)
                @php($available = (int) $product->available_quantity)
                <li class="card flex flex-col" wire:key="product-{{ $product->id }}">
                    <a href="{{ route('pharmacy.product', $product) }}" class="block rounded-t-xl bg-navy-50">
                        @if ($product->primaryImage)
                            <img src="{{ $product->primaryImage->url('md') }}" srcset="{{ $product->primaryImage->srcset() }}" sizes="(min-width: 1280px) 280px, (min-width: 640px) 45vw, 92vw" alt="{{ $product->primaryImage->alt_text ?: $product->name }}" class="aspect-[4/3] w-full rounded-t-xl object-contain" loading="lazy" width="480" height="360">
                        @else
                            <div class="grid aspect-[4/3] place-items-center text-navy-300" role="img" aria-label="{{ __('No photo for :product', ['product' => $product->name]) }}"><svg class="size-12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.3" aria-hidden="true"><rect x="3" y="9" width="18" height="6" rx="3" transform="rotate(-35 12 12)"/><path d="m12 8.500 0 7" transform="rotate(-35 12 12)"/></svg></div>
                        @endif
                    </a>
                    <div class="flex flex-1 flex-col p-4">
                        <h2 class="text-sm leading-snug font-semibold"><a href="{{ route('pharmacy.product', $product) }}" class="hover:underline">{{ $product->name }}</a></h2>
                        <p class="mt-1 text-xs text-slate-600">{{ $product->manufacturer->name }} · {{ $product->unit }}</p>
                        <p class="mt-1 text-xs text-slate-600">{{ __('Barcode') }}: <x-ltr>{{ $product->barcode }}</x-ltr></p>
                        <div class="mt-3 flex items-end justify-between gap-2">
                            <div>
                                <p class="text-lg font-bold text-navy-900"><x-money :minor="$product->sale_price_minor" /></p>
                                @if ($showOriginal && $product->original_price_minor > $product->sale_price_minor)
                                    <p class="text-xs text-slate-600">{{ __('Reference price') }}: <s><x-money :minor="$product->original_price_minor" /></s></p>
                                @endif
                            </div>
                            @if ($available > 0)
                                <x-badge tone="emerald">{{ __('In stock') }} · <x-ltr>{{ $available }}</x-ltr></x-badge>
                            @else
                                <x-badge tone="slate">{{ __('Out of stock') }}</x-badge>
                            @endif
                        </div>
                        <div class="mt-3 flex items-center justify-between gap-2 border-t border-line pt-3">
                            <x-qty :product-id="$product->id" :name="$product->name" :value="(int) ($quantities[$product->id] ?? 0)" :disabled="$available <= 0 && (int) ($quantities[$product->id] ?? 0) === 0" />
                            @if (($quantities[$product->id] ?? 0) > 0)
                                <span class="text-xs font-semibold text-emerald-800">{{ __('In cart') }}</span>
                            @endif
                        </div>
                        @error('qty.'.$product->id)<p id="qty-error-{{ $product->id }}" class="field-error" role="alert">{{ $message }}</p>@enderror
                        @if (($quantities[$product->id] ?? 0) > $available)
                            <p class="field-error">{{ __('Only :n available right now.', ['n' => $available]) }}</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-6">{{ $products->links() }}</div>
    @endif
</div>
