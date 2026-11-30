<?php

namespace App\Livewire;

use App\Exceptions\BusinessRuleException;
use App\Models\Agent;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Services\CartService;
use App\Services\Settings;
use App\Support\Text;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Catalog extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $manufacturer = '';

    #[Url(except: '')]
    public string $agent = '';

    #[Url(except: '')]
    public string $availability = '';

    /** @var array<int, int|string> product id => quantity typed in the row */
    public array $quantities = [];

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'category', 'manufacturer', 'agent', 'availability'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'category', 'manufacturer', 'agent', 'availability']);
        $this->resetPage();
    }

    public function setQuantity(int $productId, mixed $quantity): void
    {
        $user = Auth::user();
        abort_unless($user?->canShop(), 403);
        $quantity = filter_var($quantity, FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 0) {
            $this->addError('qty.'.$productId, __('Enter a valid quantity.'));

            return;
        }
        $this->resetErrorBag('qty.'.$productId);
        try {
            app(CartService::class)->setQuantity($user->pharmacy, Product::findOrFail($productId), $quantity);
            $this->quantities[$productId] = $quantity;
            $this->dispatch('cart-updated');
        } catch (BusinessRuleException $e) {
            $this->addError('qty.'.$productId, $e->getMessage());
        }
    }

    public function step(int $productId, int $delta): void
    {
        $current = (int) (app(CartService::class)->quantities(Auth::user()->pharmacy)[$productId] ?? 0);
        $this->setQuantity($productId, max(0, $current + $delta));
    }

    public function render(): View
    {
        $user = Auth::user();
        abort_unless($user?->canShop(), 403);
        $query = Product::query()->select('products.*')->published()->withAvailability()->with(['manufacturer', 'category', 'primaryImage']);
        $term = trim($this->search);
        if ($term !== '') {
            // An exact barcode wins; otherwise search by name and barcode prefix.
            $exact = Product::published()->where('barcode', $term)->exists();
            $query->when($exact, fn ($q) => $q->where('barcode', $term), function ($q) use ($term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], Text::normalize($term)).'%';
                $q->where(fn ($q) => $q->where('name_search', 'like', $like)->orWhere('barcode', 'like', str_replace(['%', '_'], ['\%', '\_'], $term).'%'));
            });
        }
        $query->when($this->category !== '', fn ($q) => $q->where('category_id', (int) $this->category))
            ->when($this->manufacturer !== '', fn ($q) => $q->where('manufacturer_id', (int) $this->manufacturer))
            ->when($this->agent !== '', fn ($q) => $q->where('agent_id', (int) $this->agent));
        if ($this->availability !== '') {
            $query->whereRaw('(SELECT COALESCE(SUM(b.quantity_on_hand - b.quantity_reserved), 0) FROM inventory_batches b WHERE b.product_id = products.id AND b.quarantined_at IS NULL AND b.expiry_date > ?) '.($this->availability === 'in' ? '> 0' : '<= 0'), [now(config('sendian.timezone'))->toDateString()]);
        }
        $products = $query->orderBy('name')->paginate(24);
        $inCart = app(CartService::class)->quantities($user->pharmacy);
        foreach ($products as $product) {
            $this->quantities[$product->id] = $inCart[$product->id] ?? 0;
        }

        return view('livewire.catalog', [
            'products' => $products,
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'manufacturers' => Manufacturer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'agents' => Agent::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'showOriginal' => app(Settings::class)->showOriginalPrice(),
        ]);
    }
}
