@php($available = (int) $product->available_quantity)
<x-layouts.pharmacy :title="$product->name">
    <x-page-header :title="$product->name" :back="route('pharmacy.catalog')" :back-label="__('Back to catalog')" />
    <div class="grid gap-6 lg:grid-cols-2">
        <section aria-label="{{ __('Product photos') }}" x-data="{ active: 0 }">
            @if ($product->images->isEmpty())
                <div class="card grid aspect-[4/3] place-items-center text-slate-500" role="img" aria-label="{{ __('No photo for :product', ['product' => $product->name]) }}">{{ __('No photo yet') }}</div>
            @else
                <div class="card overflow-hidden bg-navy-50">
                    @foreach ($product->images as $i => $image)
                        <img x-show="active === {{ $i }}" @if ($i > 0) x-cloak @endif src="{{ $image->url('lg') }}" srcset="{{ $image->srcset() }}" sizes="(min-width: 1024px) 560px, 94vw" alt="{{ $image->alt_text ?: __(':product — photo :n', ['product' => $product->name, 'n' => $i + 1]) }}" class="aspect-[4/3] w-full object-contain" width="960" height="720">
                    @endforeach
                </div>
                @if ($product->images->count() > 1)
                    <ul class="mt-3 flex flex-wrap gap-2">
                        @foreach ($product->images as $i => $image)
                            <li><button type="button" @click="active = {{ $i }}" :aria-pressed="(active === {{ $i }}).toString()" class="rounded-lg border-2 bg-white p-0.5" :class="active === {{ $i }} ? 'border-emerald-600' : 'border-line'" aria-label="{{ __('Show photo :n', ['n' => $i + 1]) }}"><img src="{{ $image->url('sm') }}" alt="" class="size-16 rounded object-contain" width="160" height="160"></button></li>
                        @endforeach
                    </ul>
                @endif
            @endif
        </section>
        <section class="card card-body" aria-label="{{ __('Product details') }}">
            <p class="text-2xl font-bold text-navy-900"><x-money :minor="$product->sale_price_minor" /> <span class="text-sm font-normal text-slate-600">/ {{ $product->unit }}</span></p>
            @if ($showOriginal && $product->original_price_minor > $product->sale_price_minor)
                <p class="text-sm text-slate-600">{{ __('Reference price') }}: <s><x-money :minor="$product->original_price_minor" /></s></p>
            @endif
            <p class="mt-1 text-xs text-slate-600">{{ __('Prices exclude tax.') }}</p>
            <div class="mt-3">
                @if ($available > 0)<x-badge tone="emerald">{{ __('In stock') }} · <x-ltr>{{ $available }}</x-ltr></x-badge>@else<x-badge tone="slate">{{ __('Out of stock') }}</x-badge>@endif
            </div>
            <div class="mt-5">
                @if ($available > 0 || $inCart > 0)
                    <livewire:add-to-cart :product-id="$product->id" :quantity="$inCart" />
                @else
                    <p class="text-sm text-slate-700">{{ __('This product cannot be ordered right now.') }}</p>
                @endif
            </div>
            <dl class="dl mt-6 border-t border-line pt-4">
                <dt>{{ __('Barcode') }}</dt><dd><x-ltr>{{ $product->barcode }}</x-ltr></dd>
                <dt>{{ __('Manufacturer') }}</dt><dd>{{ $product->manufacturer->name }}</dd>
                @if ($product->agent)<dt>{{ __('Agent') }}</dt><dd>{{ $product->agent->name }}</dd>@endif
                <dt>{{ __('Category') }}</dt><dd>{{ $product->category->name }}</dd>
                <dt>{{ __('Sale unit') }}</dt><dd>{{ $product->unit }}</dd>
            </dl>
            @if ($product->description)<p class="mt-4 text-sm whitespace-pre-line text-slate-700">{{ $product->description }}</p>@endif
        </section>
    </div>
</x-layouts.pharmacy>
