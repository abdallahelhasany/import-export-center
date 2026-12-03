<?php

namespace App\Exports;

use App\Imports\ProductSchema;
use App\Models\Product;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/** Writes products to a CSV or XLSX file with the chosen columns, in id order, in chunks. */
final class ProductExporter
{
    /**
     * @param  list<string>  $columns  keys from ProductSchema::exportColumns()
     * @param  array{category?: string|null, only_active?: bool}  $filters
     * @return int number of product rows written
     */
    public function write(string $path, string $format, array $columns, array $filters = []): int
    {
        $labels = ProductSchema::exportColumns();
        $columns = array_values(array_filter(array_keys($labels), fn ($key) => in_array($key, $columns, true)));

        $writer = $format === 'xlsx' ? new XlsxWriter : new CsvWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(array_map(fn ($key) => $labels[$key], $columns)));

        $count = 0;
        $this->query($filters)->chunkById(500, function ($products) use ($writer, $columns, &$count): void {
            foreach ($products as $product) {
                $writer->addRow(Row::fromValues(array_map(fn ($key) => $this->cell($product, $key), $columns)));
                $count++;
            }
        });

        $writer->close();

        return $count;
    }

    private function query(array $filters)
    {
        return Product::query()
            ->when(($filters['category'] ?? null) !== null && $filters['category'] !== '', fn ($q) => $q->where('category', $filters['category']))
            ->when($filters['only_active'] ?? false, fn ($q) => $q->where('active', true))
            ->orderBy('id');
    }

    private function cell(Product $product, string $key): string|int|float
    {
        return match ($key) {
            'active' => $product->active ? 'yes' : 'no',
            'price' => $product->price,
            'stock' => $product->stock,
            'created_at', 'updated_at' => $product->{$key}?->format('Y-m-d H:i:s') ?? '',
            default => (string) ($product->{$key} ?? ''),
        };
    }
}
