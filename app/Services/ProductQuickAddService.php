<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Variant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProductQuickAddService
{
    public const MAX_VARIANTS = 60;

    /**
     * Create a product with photos and one variant per colour/size combination in a single step.
     *
     * @param  array{name:string,name_bn?:?string,category_id:int,description:string,description_bn?:?string,status:string,featured?:bool,price:int,sale_price?:?int,colors?:array<int,string>,sizes?:array<int,string>,stock?:int,photos?:array<int,UploadedFile>}  $data
     *                                                                                                                                                                                                                                                                      Prices are in paisa.
     */
    public function create(array $data, ?int $actor = null): Product
    {
        $colors = $this->clean($data['colors'] ?? [], 'Standard');
        $sizes = $this->clean($data['sizes'] ?? [], 'Free size');
        if (count($colors) * count($sizes) > self::MAX_VARIANTS) {
            throw ValidationException::withMessages(['colors' => 'Too many colour and size combinations (maximum '.self::MAX_VARIANTS.').']);
        }
        $photos = array_values(array_filter((array) ($data['photos'] ?? [])));
        $mediaIds = [];
        foreach ($photos as $index => $photo) {
            $alt = $data['name'].($index > 0 ? ' '.($index + 1) : '');
            $mediaIds[] = app(MediaService::class)->upload($photo, mb_substr($alt, 0, 255))->id;
        }
        $stock = max(0, (int) ($data['stock'] ?? 0));

        return DB::transaction(function () use ($data, $colors, $sizes, $mediaIds, $stock, $actor) {
            $product = Product::create([
                'name' => $data['name'],
                'name_bn' => $data['name_bn'] ?? null,
                'slug' => $this->uniqueSlug($data['name']),
                'category_id' => $data['category_id'],
                'description' => $data['description'],
                'description_bn' => $data['description_bn'] ?? null,
                'status' => $data['status'],
                'featured' => (bool) ($data['featured'] ?? false),
            ]);
            $product->media()->sync(collect($mediaIds)->mapWithKeys(fn ($id, $index) => [$id => ['position' => $index]])->all());
            $position = 0;
            foreach ($colors as $color) {
                foreach ($sizes as $size) {
                    $position++;
                    $variant = Variant::create([
                        'product_id' => $product->id,
                        'sku' => 'MB-'.$product->id.'-'.$position,
                        'size' => $size,
                        'color' => $color,
                        'price' => $data['price'],
                        'sale_price' => $data['sale_price'] ?? null,
                        'stock' => $stock,
                        'reserved' => 0,
                        'low_stock_threshold' => 5,
                    ]);
                    if ($stock > 0) {
                        StockMovement::create(['variant_id' => $variant->id, 'user_id' => $actor, 'quantity' => $stock, 'reason' => 'Opening stock']);
                    }
                }
            }

            return $product;
        });
    }

    /**
     * Add the missing colour and size combinations to an existing product. Prices are in paisa.
     *
     * @param  array<int, mixed>  $colors
     * @param  array<int, mixed>  $sizes
     * @return int number of options created
     */
    public function addOptions(Product $product, array $colors, array $sizes, int $price, ?int $salePrice, int $stock, ?int $actor = null): int
    {
        $colors = $this->clean($colors, 'Standard');
        $sizes = $this->clean($sizes, 'Free size');
        if (count($colors) * count($sizes) > self::MAX_VARIANTS) {
            throw ValidationException::withMessages(['colors' => 'Too many colour and size combinations (maximum '.self::MAX_VARIANTS.').']);
        }

        return DB::transaction(function () use ($product, $colors, $sizes, $price, $salePrice, $stock, $actor) {
            $created = 0;
            $position = Variant::where('product_id', $product->id)->count();
            foreach ($colors as $color) {
                foreach ($sizes as $size) {
                    if (Variant::where('product_id', $product->id)->where('color', $color)->where('size', $size)->exists()) {
                        continue;
                    }
                    do {
                        $position++;
                        $sku = 'MB-'.$product->id.'-'.$position;
                    } while (Variant::where('sku', $sku)->exists());
                    $variant = Variant::create(['product_id' => $product->id, 'sku' => $sku, 'size' => $size, 'color' => $color, 'price' => $price, 'sale_price' => $salePrice, 'stock' => max(0, $stock), 'reserved' => 0, 'low_stock_threshold' => 5]);
                    if ($stock > 0) {
                        StockMovement::create(['variant_id' => $variant->id, 'user_id' => $actor, 'quantity' => $stock, 'reason' => 'Opening stock']);
                    }
                    $created++;
                }
            }

            return $created;
        });
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    private function clean(array $values, string $default): array
    {
        $parts = [];
        foreach ($values as $value) {
            foreach (preg_split('/[,;\n،]+/u', (string) $value) ?: [] as $part) {
                $parts[] = mb_substr(trim($part), 0, 50);
            }
        }
        $values = array_values(array_unique(array_filter($parts, fn ($value) => $value !== '')));

        return $values === [] ? [$default] : $values;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $counter = 2;
        while (Product::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
