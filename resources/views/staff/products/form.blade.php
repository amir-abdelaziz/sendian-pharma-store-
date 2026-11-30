@php
    use App\Support\Money;
    $exists = $product->exists;
@endphp
<x-layouts.staff :title="$exists ? $product->name : __('Add product')">
    <x-page-header :title="$exists ? __('Edit product') : __('Add product')" :subtitle="$exists ? $product->name : null" :back="route('staff.products.index')" :back-label="__('All products')">
        @if ($exists && auth()->user()->hasPermission('inventory.manage'))<a href="{{ route('staff.inventory.create', ['product' => $product->id]) }}" class="btn btn-secondary">{{ __('Receive stock') }}</a>@endif
    </x-page-header>
    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ $exists ? route('staff.products.update', $product) : route('staff.products.store') }}" class="card card-body space-y-4 lg:col-span-2" novalidate>
            @csrf @if ($exists) @method('PUT') @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="name" :label="__('Product name')" :value="$product->name" required class="sm:col-span-2" />
                <x-field name="barcode" :label="__('Barcode')" :value="$product->barcode" required ltr inputmode="numeric" :hint="__('Stored as text. Leading zeroes are kept.')" />
                <x-field name="unit" :label="__('Sale unit')" :value="$product->unit" required :placeholder="__('Box, bottle, strip…')" />
                <x-field name="manufacturer_id" as="select" :label="__('Manufacturer')" :value="$product->manufacturer_id" required placeholder="—" :options="$manufacturers->pluck('name', 'id')" />
                <x-field name="agent_id" as="select" :label="__('Agent / distributor')" :value="$product->agent_id" placeholder="—" :options="$agents->pluck('name', 'id')" />
                <x-field name="category_id" as="select" :label="__('Category')" :value="$product->category_id" required placeholder="—" :options="$categories->pluck('name', 'id')" class="sm:col-span-2" />
                <x-field name="sale_price" :label="__('Selling price')" :value="$exists ? Money::toDecimal($product->sale_price_minor) : null" required ltr inputmode="decimal" :hint="__('The price pharmacies pay at checkout (:currency, before tax).', ['currency' => Money::currency()])" />
                <x-field name="original_price" :label="__('Original price')" :value="$exists ? Money::toDecimal($product->original_price_minor) : null" required ltr inputmode="decimal" :hint="__('Staff-visible. Shown to pharmacies as a reference price only if enabled in settings.')" />
                <x-field name="cost_price" :label="__('Acquisition cost')" :value="$exists && $product->cost_price_minor !== null ? Money::toDecimal($product->cost_price_minor) : null" ltr inputmode="decimal" :hint="__('Staff only. Never shown to pharmacies.')" />
                <x-field name="description" as="textarea" :label="__('Description')" :value="$product->description" class="sm:col-span-2" />
            </div>
            <label class="flex items-start gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="checkbox mt-0.5" @checked(old('is_active', $product->is_active)) @disabled($product->archived_at)> <span><span class="font-medium text-navy-900">{{ __('Published') }}</span><span class="block text-slate-600">{{ __('Visible to pharmacies and available to order.') }}</span></span></label>
            <button class="btn btn-primary">{{ $exists ? __('Save product') : __('Create product') }}</button>
        </form>

        <aside class="space-y-5">
            @if ($exists)
                <section class="card card-body" aria-labelledby="photos-heading">
                    <h2 id="photos-heading" class="card-title">{{ __('Photos') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('The first photo marked as primary is shown in the catalog. Drag to reorder, or use the arrow buttons.') }}</p>
                    @if ($product->images->isEmpty())
                        <p class="mt-3 rounded-lg border border-dashed border-line p-4 text-center text-sm text-slate-600">{{ __('No photos yet.') }}</p>
                    @else
                        <form id="image-order-form" method="POST" action="{{ route('staff.products.images.reorder', $product) }}" class="hidden">@csrf</form>
                        <ul class="mt-3 grid grid-cols-2 gap-3" data-sortable="image-order-form" data-testid="image-list">
                            @foreach ($product->images as $i => $image)
                                <li class="rounded-lg border {{ $image->is_primary ? 'border-emerald-500' : 'border-line' }} p-2" draggable="true" data-image-id="{{ $image->id }}">
                                    <img src="{{ $image->url('sm') }}" alt="{{ $image->alt_text ?: __('Photo :n of :product', ['n' => $i + 1, 'product' => $product->name]) }}" class="aspect-square w-full rounded object-contain" width="160" height="160">
                                    <p class="mt-1 text-center text-xs font-semibold">@if ($image->is_primary)<span class="text-emerald-800" data-testid="primary-marker">{{ __('Primary') }}</span>@else<span class="text-slate-600">{{ __('Photo :n', ['n' => $i + 1]) }}</span>@endif</p>
                                    <div class="mt-2 flex flex-wrap justify-center gap-1">
                                        @foreach ([['up', '←', __('Move earlier')], ['down', '→', __('Move later')]] as [$action, $glyph, $label])
                                            <form method="POST" action="{{ route('staff.products.images.update', [$product, $image]) }}">@csrf @method('PUT')<input type="hidden" name="action" value="{{ $action }}"><button class="btn btn-sm btn-secondary px-2" aria-label="{{ $label }} — {{ __('Photo :n', ['n' => $i + 1]) }}" @disabled(($action === 'up' && $i === 0) || ($action === 'down' && $i === $product->images->count() - 1))><span aria-hidden="true" class="rtl:rotate-180">{{ $glyph }}</span></button></form>
                                        @endforeach
                                        @unless ($image->is_primary)
                                            <form method="POST" action="{{ route('staff.products.images.update', [$product, $image]) }}">@csrf @method('PUT')<input type="hidden" name="action" value="primary"><button class="btn btn-sm btn-secondary">{{ __('Make primary') }}<span class="sr-only"> — {{ __('Photo :n', ['n' => $i + 1]) }}</span></button></form>
                                        @endunless
                                        <form method="POST" action="{{ route('staff.products.images.destroy', [$product, $image]) }}" data-confirm="{{ __('Remove this photo?') }}" data-confirm-label="{{ __('Remove') }}">@csrf @method('DELETE')<button class="btn btn-sm btn-danger-outline">{{ __('Remove') }}<span class="sr-only"> — {{ __('Photo :n', ['n' => $i + 1]) }}</span></button></form>
                                    </div>
                                    <details class="mt-2 text-xs"><summary class="cursor-pointer font-medium text-navy-700">{{ __('Replace or describe') }}</summary>
                                        <form method="POST" action="{{ route('staff.products.images.update', [$product, $image]) }}" class="mt-2 space-y-1">@csrf @method('PUT')<input type="hidden" name="action" value="alt"><label class="block font-medium" for="alt-{{ $image->id }}">{{ __('Image description') }}</label><input id="alt-{{ $image->id }}" name="alt_text" value="{{ $image->alt_text }}" class="input" maxlength="200"><button class="btn btn-sm btn-secondary">{{ __('Save') }}</button></form>
                                        <form method="POST" action="{{ route('staff.products.images.update', [$product, $image]) }}" enctype="multipart/form-data" class="mt-2 space-y-1">@csrf @method('PUT')<input type="hidden" name="action" value="replace"><label class="block font-medium" for="rep-{{ $image->id }}">{{ __('Replacement photo') }}</label><input id="rep-{{ $image->id }}" type="file" name="image" class="input-file" accept=".jpg,.jpeg,.png,.webp" required><button class="btn btn-sm btn-secondary">{{ __('Replace') }}</button></form>
                                    </details>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form method="POST" action="{{ route('staff.products.images.store', $product) }}" enctype="multipart/form-data" class="mt-4 space-y-3 border-t border-line pt-4" novalidate x-data="{ previews: [] }">
                        @csrf
                        <div>
                            <label for="images" class="field-label">{{ __('Add photos') }}</label>
                            <input id="images" type="file" name="images[]" multiple accept=".jpg,.jpeg,.png,.webp" class="input-file" required @change="previews = [...$event.target.files].map(f => URL.createObjectURL(f))" @error('images') aria-invalid="true" @enderror @error('images.*') aria-invalid="true" @enderror>
                            <p class="field-hint">{{ __('JPG, PNG or WebP, up to :size MB each.', ['size' => round(config('sendian.uploads.product_image_max_kb') / 1024, 1)]) }}</p>
                            @foreach ($errors->get('images.*') as $messages)<p class="field-error">{{ $messages[0] }}</p>@endforeach
                            @error('images')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="flex flex-wrap gap-2" x-show="previews.length" x-cloak aria-label="{{ __('Preview') }}"><template x-for="src in previews" :key="src"><img :src="src" alt="" class="size-16 rounded border border-line object-contain"></template></div>
                        <x-field name="alt_text" :label="__('Image description')" :hint="__('Read by screen readers. Defaults to the product name.')" />
                        <button class="btn btn-secondary">{{ __('Upload photos') }}</button>
                    </form>
                </section>
                <section class="card card-body">
                    <h2 class="card-title">{{ $product->archived_at ? __('Archived product') : __('Archive') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('Archiving hides the product everywhere but keeps it on past orders and invoices.') }}</p>
                    <form method="POST" action="{{ route('staff.products.archive', $product) }}" class="mt-3" @unless ($product->archived_at) data-confirm="{{ __('Archive :product? Pharmacies will no longer see it.', ['product' => $product->name]) }}" data-confirm-label="{{ __('Archive') }}" @endunless>
                        @csrf<button class="btn {{ $product->archived_at ? 'btn-secondary' : 'btn-danger-outline' }}">{{ $product->archived_at ? __('Restore product') : __('Archive product') }}</button>
                    </form>
                </section>
            @else
                <section class="card card-body text-sm text-slate-700"><p>{{ __('Save the product first, then add its photos.') }}</p></section>
            @endif
        </aside>
    </div>
</x-layouts.staff>
