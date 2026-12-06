<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class DemoProductsSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            ['name' => 'Celestial Sticker Pack', 'price' => '85.00', 'category' => 'stickers'],
            ['name' => 'Pastel Icons Sticker Sheet', 'price' => '60.00', 'category' => 'stickers'],
            ['name' => 'Little Moments Stickers', 'price' => '72.50', 'category' => 'stickers'],
            ['name' => 'Lilac Mechanical Keyboard', 'price' => '2450.00', 'category' => 'keyboards'],
            ['name' => 'Cloud White Keyboard', 'price' => '2190.00', 'category' => 'keyboards'],
            ['name' => 'Midnight Glow Keyboard', 'price' => '2790.00', 'category' => 'keyboards'],
            ['name' => 'Desk Daydream Set', 'price' => '680.00', 'category' => 'sets'],
            ['name' => 'Soft Focus Starter Set', 'price' => '540.00', 'category' => 'sets'],
            ['name' => 'Starlight Gift Set', 'price' => '790.00', 'category' => 'sets'],
        ];

        foreach ($products as $product) {
            Product::query()->firstOrCreate(
                ['name' => $product['name'], 'category' => $product['category']],
                ['price' => $product['price'], 'image' => null],
            );
        }
    }
}
