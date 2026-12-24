<?php

namespace Database\Factories;

use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Service> */
class ServiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Dental Cleaning', 'Root Canal', 'Teeth Whitening', 'Laser Hair Removal', 'Botox', 'Skin Facial']),
            'description' => fake()->sentence(),
            'duration_minutes' => fake()->randomElement([30, 45, 60]),
            'price' => fake()->randomElement([500000, 900000, 1500000, 2500000]),
            'is_active' => true,
        ];
    }
}
