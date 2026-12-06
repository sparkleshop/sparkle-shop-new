<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'token_hash' => hash('sha256', fake()->unique()->lexify(str_repeat('?', 80))),
            'name' => fake()->name(),
            'phone' => '201000000000',
            'location' => fake()->city(),
        ];
    }
}
