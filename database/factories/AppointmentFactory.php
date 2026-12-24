<?php

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Appointment> */
class AppointmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'patient_id' => User::factory()->patient(),
            'doctor_id' => User::factory()->doctor(),
            'service_id' => Service::factory(),
            'starts_at' => $start = fake()->dateTimeBetween('+1 day', '+14 days')->setTime(fake()->numberBetween(9, 16), 0),
            'ends_at' => (clone $start)->modify('+30 minutes'),
            'status' => AppointmentStatus::Pending,
            'price_snapshot' => 900000,
        ];
    }
}
