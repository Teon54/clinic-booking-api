<?php

namespace Tests\Feature;

/**
 * Availability responses are cached for 5 minutes, so every write that can
 * change the slot list must invalidate that cache — otherwise patients are
 * offered slots that no longer exist (or miss slots that just opened up).
 */
class AvailabilityCacheTest extends ClinicTestCase
{
    /** @return list<array{starts_at: string, ends_at: string}> */
    private function slots(): array
    {
        return $this->getJson('/api/v1/availability?'.http_build_query([
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'date' => $this->bookingDay->toDateString(),
        ]))->assertOk()->json('data.slots');
    }

    public function test_replacing_weekly_schedule_invalidates_cached_availability(): void
    {
        // Warm the cache: 09:00–12:00 with a 30-minute service => 6 slots.
        $this->assertCount(6, $this->slots());

        // Reception moves the doctor to afternoons, every weekday.
        $schedules = collect(range(1, 7))->map(fn (int $weekday) => [
            'weekday' => $weekday, 'start_time' => '14:00', 'end_time' => '16:00',
        ])->all();

        $this->actingAs($this->receptionist)
            ->putJson("/api/v1/doctors/{$this->doctor->id}/schedule", ['schedules' => $schedules])
            ->assertOk();

        $slots = $this->slots();

        $this->assertCount(4, $slots);
        $this->assertSame($this->slotAt(14)->toIso8601String(), $slots[0]['starts_at']);
    }

    public function test_changing_service_duration_invalidates_cached_availability(): void
    {
        $this->assertCount(6, $this->slots());

        $this->actingAs($this->admin)
            ->putJson("/api/v1/services/{$this->service->id}", [
                'name' => $this->service->name,
                'duration_minutes' => 60,
                'price' => $this->service->price,
            ])
            ->assertOk();

        // 09:00–12:00 with a 60-minute service => 3 slots, not the cached 6.
        $this->assertCount(3, $this->slots());
    }
}
