<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WorkingSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkingSchedule> */
class WorkingScheduleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'doctor_id' => User::factory()->doctor(),
            'weekday' => fake()->numberBetween(1, 6),
            'start_time' => '09:00',
            'end_time' => '17:00',
        ];
    }
}
