<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Pharmacy;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class CartService
{
    public const MAX_LINE_QUANTITY = 100000;

    public function cart(Pharmacy $pharmacy): Cart
    {
        return Cart::firstOrCreate(['pharmacy_id' => $pharmacy->id]);
    }

    /** Set the quantity of a product in the cart; zero removes the line. */
    public function setQuantity(Pharmacy $pharmacy, Product $product, int $quantity): void
    {
        if ($quantity < 0 || $quantity > self::MAX_LINE_QUANTITY) {
            throw new BusinessRuleException(__('Enter a valid quantity.'));
        }
        DB::transaction(function () use ($pharmacy, $product, $quantity) {
            $cart = $this->cart($pharmacy);
            if ($quantity === 0) {
                CartItem::where('cart_id', $cart->id)->where('product_id', $product->id)->delete();

                return;
            }
            if (! $product->is_active || $product->archived_at !== null) {
                throw new BusinessRuleException(__('This product is not available.'));
            }
            $item = CartItem::where('cart_id', $cart->id)->where('product_id', $product->id)->lockForUpdate()->first();
            if ($item) {
                $item->update(['quantity' => $quantity]);
            } else {
                CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => $quantity, 'seen_price_minor' => $product->sale_price_minor]);
            }
            $cart->touch();
        });
    }

    public function add(Pharmacy $pharmacy, Product $product, int $quantity = 1): void
    {
        $current = (int) CartItem::where('cart_id', $this->cart($pharmacy)->id)->where('product_id', $product->id)->value('quantity');
        $this->setQuantity($pharmacy, $product, $current + $quantity);
    }

    public function count(Pharmacy $pharmacy): int
    {
        return (int) CartItem::whereIn('cart_id', Cart::where('pharmacy_id', $pharmacy->id)->select('id'))->count();
    }

    /** @return array<int, int> product id => quantity */
    public function quantities(Pharmacy $pharmacy): array
    {
        return CartItem::whereIn('cart_id', Cart::where('pharmacy_id', $pharmacy->id)->select('id'))->pluck('quantity', 'product_id')->all();
    }
}
