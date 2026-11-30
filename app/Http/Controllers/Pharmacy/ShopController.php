<?php

namespace App\Http\Controllers\Pharmacy;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CartService;
use App\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShopController extends Controller
{
    public function catalog(): View
    {
        return view('pharmacy.catalog');
    }

    public function product(Request $request, Product $product, CartService $carts, Settings $settings): View
    {
        abort_unless($product->is_active && $product->archived_at === null, 404);
        $product = Product::withAvailability()->addSelect('products.*')->with(['manufacturer', 'agent', 'category', 'images'])->findOrFail($product->id);

        return view('pharmacy.product', [
            'product' => $product,
            'inCart' => $carts->quantities($request->user()->pharmacy)[$product->id] ?? 0,
            'showOriginal' => $settings->showOriginalPrice(),
        ]);
    }

    public function cart(): View
    {
        return view('pharmacy.cart');
    }

    public function checkout(): View
    {
        return view('pharmacy.checkout');
    }
}
