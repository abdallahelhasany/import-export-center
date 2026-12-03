<?php

namespace App\Imports;

/**
 * The single description of the product entity used by import (mapping, validation)
 * and export (column choice, headers).
 */
final class ProductSchema
{
    /**
     * @return array<string, array{label: string, required: bool, aliases: list<string>}>
     */
    public static function fields(): array
    {
        return [
            'sku' => ['label' => 'SKU', 'required' => true, 'aliases' => ['sku', 'code', 'product code', 'item code', 'item']],
            'name' => ['label' => 'Name', 'required' => true, 'aliases' => ['name', 'product', 'product name', 'title']],
            'category' => ['label' => 'Category', 'required' => false, 'aliases' => ['category', 'type', 'group']],
            'price' => ['label' => 'Price', 'required' => true, 'aliases' => ['price', 'unit price', 'amount', 'cost']],
            'stock' => ['label' => 'Stock', 'required' => false, 'aliases' => ['stock', 'quantity', 'qty', 'on hand', 'inventory']],
            'active' => ['label' => 'Active', 'required' => false, 'aliases' => ['active', 'enabled', 'status', 'available']],
        ];
    }

    /** @return list<string> */
    public static function requiredKeys(): array
    {
        return array_keys(array_filter(self::fields(), fn (array $f) => $f['required']));
    }

    /** Export may also carry the two timestamps. */
    public static function exportColumns(): array
    {
        $columns = array_map(fn (array $f) => $f['label'], self::fields());
        $columns['created_at'] = 'Created at';
        $columns['updated_at'] = 'Updated at';

        return $columns;
    }

    /**
     * Best-guess mapping from file headers to fields, by normalised header text.
     *
     * @param  list<string>  $headers
     * @return array<string, int|null>
     */
    public static function guessMapping(array $headers): array
    {
        $normalised = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $headers);
        $used = [];
        $mapping = [];

        foreach (self::fields() as $key => $field) {
            $mapping[$key] = null;
            foreach ($normalised as $index => $header) {
                if (! in_array($index, $used, true) && in_array($header, $field['aliases'], true)) {
                    $mapping[$key] = $index;
                    $used[] = $index;
                    break;
                }
            }
        }

        return $mapping;
    }
}
