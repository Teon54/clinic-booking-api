<?php

namespace Database\Factories;

use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DoctorProfile> */
class DoctorProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->doctor(),
            'specialty' => fake()->randomElement(['Dentist', 'Orthodontist', 'Dermatologist', 'Laser Specialist']),
            'bio' => fake()->sentence(),
            'is_active' => true,
        ];
    }
}
