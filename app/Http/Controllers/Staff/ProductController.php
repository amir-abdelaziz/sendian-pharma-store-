<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\CatalogService;
use App\Support\Money;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private CatalogService $catalog) {}

    public function index(Request $request): View
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'integer'], 'manufacturer' => ['nullable', 'integer'],
            'state' => ['nullable', Rule::in(['published', 'hidden', 'archived'])],
        ]);
        $products = Product::query()->select('products.*')->withAvailability()->with(['manufacturer:id,name', 'category:id,name', 'primaryImage'])
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], Text::normalize($v)).'%';
                $q->where(fn ($q) => $q->where('name_search', 'like', $like)->orWhere('barcode', 'like', str_replace(['%', '_'], ['\%', '\_'], trim($v)).'%'));
            })
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('category_id', $v))
            ->when($f['manufacturer'] ?? null, fn ($q, $v) => $q->where('manufacturer_id', $v))
            ->when(($f['state'] ?? null) === 'published', fn ($q) => $q->published())
            ->when(($f['state'] ?? null) === 'hidden', fn ($q) => $q->where('is_active', false)->whereNull('archived_at'))
            ->when(($f['state'] ?? null) === 'archived', fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->when(($f['state'] ?? null) === null, fn ($q) => $q->whereNull('archived_at')))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('staff.products.index', [
            'products' => $products, 'filters' => $f,
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'manufacturers' => Manufacturer::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        return view('staff.products.form', ['product' => new Product(['is_active' => false])] + $this->references());
    }

    public function store(Request $request): RedirectResponse
    {
        $product = $this->catalog->saveProduct(null, $this->validated($request, null), $request->user());

        return redirect()->route('staff.products.edit', $product)->with('status', __('The product was created. You can add photos now.'));
    }

    public function edit(Product $product): View
    {
        $product->load('images');

        return view('staff.products.form', ['product' => $product] + $this->references());
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->catalog->saveProduct($product, $this->validated($request, $product), $request->user());

        return redirect()->route('staff.products.edit', $product)->with('status', __('The product was saved.'));
    }

    public function archive(Request $request, Product $product): RedirectResponse
    {
        $archive = $product->archived_at === null;
        $this->catalog->archive($product, $archive, $request->user());

        return redirect()->route('staff.products.edit', $product)->with('status', $archive ? __('The product was archived.') : __('The product was restored.'));
    }

    public function storeImage(Request $request, Product $product): RedirectResponse
    {
        $request->validate([
            'images' => ['required', 'array', 'max:8'],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.config('sendian.uploads.product_image_max_kb'), 'dimensions:max_width=6000,max_height=6000'],
            'alt_text' => ['nullable', 'string', 'max:200'],
        ], [], ['images' => __('Photos'), 'images.*' => __('Photo')]);
        foreach ($request->file('images') as $file) {
            $this->catalog->addImage($product, $file, $request->input('alt_text'));
        }

        return redirect()->route('staff.products.edit', $product)->with('status', __('The photos were added.'));
    }

    public function updateImage(Request $request, Product $product, ProductImage $image): RedirectResponse
    {
        abort_unless($image->product_id === $product->id, 404);
        $data = $request->validate([
            'action' => ['required', Rule::in(['primary', 'up', 'down', 'alt', 'replace'])],
            'alt_text' => ['nullable', 'string', 'max:200'],
            'image' => ['required_if:action,replace', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.config('sendian.uploads.product_image_max_kb')],
        ]);
        match ($data['action']) {
            'primary' => $this->catalog->setPrimary($image),
            'up' => $this->catalog->moveImage($image, -1),
            'down' => $this->catalog->moveImage($image, 1),
            'alt' => $image->update(['alt_text' => $data['alt_text'] ?? null]),
            'replace' => $this->catalog->replaceImage($image, $request->file('image')),
            default => abort(422),
        };

        return redirect()->route('staff.products.edit', $product)->with('status', __('The photos were updated.'));
    }

    public function reorderImages(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate(['order' => ['required', 'array'], 'order.*' => ['integer']]);
        $this->catalog->reorderImages($product, $data['order']);

        return redirect()->route('staff.products.edit', $product)->with('status', __('The photo order was saved.'));
    }

    public function destroyImage(Product $product, ProductImage $image): RedirectResponse
    {
        abort_unless($image->product_id === $product->id, 404);
        $this->catalog->removeImage($image);

        return redirect()->route('staff.products.edit', $product)->with('status', __('The photo was removed.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Product $product): array
    {
        $money = fn (bool $required) => [$required ? 'required' : 'nullable', 'string', 'max:20', function ($attribute, $value, $fail) {
            if (Money::tryParse($value) === null) {
                $fail(__('Enter a valid amount, for example 12.50.'));
            }
        }];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'barcode' => ['required', 'string', 'max:64', 'regex:/^[0-9A-Za-z-]+$/', Rule::unique('products', 'barcode')->ignore($product?->id)],
            'manufacturer_id' => ['required', 'integer', 'exists:manufacturers,id'],
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'unit' => ['required', 'string', 'max:40'],
            'original_price' => $money(true),
            'sale_price' => $money(true),
            'cost_price' => $money(false),
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
        ], ['barcode.regex' => __('Barcodes may contain only digits, letters and hyphens (maximum 64).')], [
            'manufacturer_id' => __('Manufacturer'), 'agent_id' => __('Agent / distributor'), 'category_id' => __('Category'),
            'original_price' => __('Original price'), 'sale_price' => __('Selling price'), 'cost_price' => __('Acquisition cost'),
        ]);
        $data['original_price_minor'] = Money::parse($data['original_price']);
        $data['sale_price_minor'] = Money::parse($data['sale_price']);
        $data['cost_price_minor'] = isset($data['cost_price']) ? Money::parse($data['cost_price']) : null;
        $data['is_active'] = $request->boolean('is_active') && ($product?->archived_at === null);
        unset($data['original_price'], $data['sale_price'], $data['cost_price']);

        return $data;
    }

    /** @return array<string, mixed> */
    private function references(): array
    {
        return [
            'categories' => Category::orderBy('name')->get(['id', 'name', 'is_active']),
            'manufacturers' => Manufacturer::orderBy('name')->get(['id', 'name', 'is_active']),
            'agents' => Agent::orderBy('name')->get(['id', 'name', 'is_active']),
        ];
    }
}
