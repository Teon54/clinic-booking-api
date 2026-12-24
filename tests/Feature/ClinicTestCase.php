<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class ClinicTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $receptionist;

    protected User $doctor;

    protected User $patient;

    protected Service $service;

    /** Next working day (not Friday) at least tomorrow. */
    protected CarbonImmutable $bookingDay;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->receptionist = User::factory()->receptionist()->create();
        $this->doctor = User::factory()->doctor('Dentist')->create();
        $this->patient = User::factory()->patient()->create();
        $this->service = Service::factory()->create([
            'name' => 'Dental Cleaning', 'duration_minutes' => 30, 'price' => 900_000,
        ]);
        $this->doctor->services()->attach($this->service);

        foreach ([1, 2, 3, 4, 5, 6, 7] as $weekday) {
            $this->doctor->workingSchedules()->create([
                'weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '12:00',
            ]);
        }

        $this->bookingDay = CarbonImmutable::tomorrow()->startOfDay();
    }

    protected function slotAt(int $hour, int $minute = 0): CarbonImmutable
    {
        return $this->bookingDay->setTime($hour, $minute);
    }

    protected function bookPayload(array $overrides = []): array
    {
        return array_merge([
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'starts_at' => $this->slotAt(9)->toIso8601String(),
        ], $overrides);
    }
}
