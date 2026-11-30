<?php

namespace App\Support;

use App\Models\Variant;
use Illuminate\Support\Str;

final class Sku
{
    /**
     * Readable unique SKU such as MB-34-RED-M, built from the product id, colour and size.
     */
    public static function generate(int $productId, ?string $color, ?string $size, ?int $ignoreVariantId = null): string
    {
        $parts = ['MB', $productId];
        foreach ([$color, $size] as $value) {
            $part = Str::upper(Str::limit(Str::slug((string) $value), 12, ''));
            if ($part !== '') {
                $parts[] = $part;
            }
        }
        $base = implode('-', $parts);
        $candidate = $base;
        $counter = 2;
        while (Variant::where('sku', $candidate)->when($ignoreVariantId, fn ($query) => $query->where('id', '!=', $ignoreVariantId))->exists()) {
            $candidate = $base.'-'.$counter++;
        }

        return $candidate;
    }
}
