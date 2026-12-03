<?php

namespace App\Imports;

use App\Models\Product;

/** Upserts by SKU, so replaying a row or re-importing a file never creates a second product. */
final class ProductRowWriter implements RowWriter
{
    public function write(array $attributes): string
    {
        $product = Product::query()->where('sku', $attributes['sku'])->first();

        if ($product === null) {
            Product::query()->create($attributes + ['stock' => 0, 'active' => true]);

            return self::CREATED;
        }

        $product->fill($attributes);
        if (! $product->isDirty()) {
            return self::UNCHANGED;
        }
        $product->save();

        return self::UPDATED;
    }
}
