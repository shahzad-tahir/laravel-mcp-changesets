<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'sku' => fake()->unique()->bothify('???-####'),
            'name' => fake()->words(3, true),
            'price_cents' => 1000,
            'stock' => 50,
            'reorder_point' => 20,
            'is_active' => true,
        ];
    }
}
