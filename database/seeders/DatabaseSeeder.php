<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->admin()->create(['name' => 'Nour Admin', 'email' => 'admin@example.test']);
        User::factory()->create(['name' => 'Mona Member', 'email' => 'member@example.test']);

        $catalogue = [
            ['KIT-1001', 'Ceramic pour-over set', 'Kitchen', '38.50', 42],
            ['KIT-1002', 'Cast iron skillet 26 cm', 'Kitchen', '54.00', 17],
            ['KIT-1003', 'Beechwood cutting board', 'Kitchen', '24.90', 63],
            ['OFF-2001', 'Walnut monitor stand', 'Office', '79.00', 25],
            ['OFF-2002', 'Wool felt desk mat', 'Office', '32.00', 88],
            ['OFF-2003', 'Linen notebook A5', 'Office', '11.50', 240],
            ['GAR-3001', 'Galvanised watering can', 'Garden', '27.00', 31],
            ['GAR-3002', 'Pruning shears', 'Garden', '22.75', 54],
            ['TRV-4001', 'Waxed canvas duffel', 'Travel', '119.00', 12],
            ['TRV-4002', 'Packing cube set', 'Travel', '29.00', 76],
        ];

        foreach ($catalogue as [$sku, $name, $category, $price, $stock]) {
            Product::query()->create(compact('sku', 'name', 'category', 'price', 'stock') + ['active' => true]);
        }
    }
}
