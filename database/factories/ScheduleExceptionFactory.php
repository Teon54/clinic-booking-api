<?php

namespace Database\Factories;

use App\Models\ScheduleException;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ScheduleException> */
class ScheduleExceptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'doctor_id' => User::factory()->doctor(),
            'date' => fake()->dateTimeBetween('+1 day', '+30 days')->format('Y-m-d'),
            'is_day_off' => true,
            'reason' => 'Leave',
        ];
    }
}
