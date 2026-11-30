<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Variant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProductDeleteService
{
    /**
     * Permanently delete a product with its options, stock history, carts and wishlist entries.
     * Products that appear in any order are kept for the order history and must be archived instead.
     */
    public function delete(Product $product): void
    {
        DB::transaction(function () use ($product) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            $variantIds = Variant::where('product_id', $locked->id)->pluck('id');
            if (OrderItem::whereIn('variant_id', $variantIds)->exists()) {
                throw ValidationException::withMessages(['product' => 'This product has been ordered, so it cannot be deleted. Set its status to Archived instead.']);
            }
            StockMovement::whereIn('variant_id', $variantIds)->delete();
            Variant::where('product_id', $locked->id)->get()->each->delete();
            $locked->delete();
        });
    }
}
