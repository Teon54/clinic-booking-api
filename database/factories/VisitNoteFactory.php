<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\VisitNote;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VisitNote> */
class VisitNoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'patient_id' => User::factory()->patient(),
            'doctor_id' => User::factory()->doctor(),
            'title' => fake()->sentence(3),
            'body' => fake()->paragraph(),
        ];
    }
}
