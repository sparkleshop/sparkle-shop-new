<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'public_id' => (string) Str::ulid(),
            'customer_id' => Customer::factory(),
            'customer_name' => fake()->name(),
            'customer_phone' => '201000000000',
            'customer_location' => fake()->city(),
            'total' => fake()->randomFloat(2, 1, 1000),
            'currency' => 'EGP',
            'status' => 'pending',
            'done_at' => null,
        ];
    }
}
