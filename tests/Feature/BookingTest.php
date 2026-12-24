<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;
use App\Notifications\AppointmentBooked;
use Illuminate\Support\Facades\Notification;

class BookingTest extends ClinicTestCase
{
    public function test_availability_returns_free_slots_inside_working_hours(): void
    {
        // 09:00–12:00 with a 30-minute service => 6 slots.
        $response = $this->getJson('/api/v1/availability?'.http_build_query([
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'date' => $this->bookingDay->toDateString(),
        ]))->assertOk();

        $this->assertCount(6, $response->json('data.slots'));
    }

    public function test_availability_excludes_booked_and_day_off(): void
    {
        Notification::fake();
        $this->actingAs($this->patient)->postJson('/api/v1/appointments', $this->bookPayload())->assertCreated();

        $slots = $this->getJson('/api/v1/availability?'.http_build_query([
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'date' => $this->bookingDay->toDateString(),
        ]))->assertOk()->json('data.slots');

        $this->assertCount(5, $slots);
        $this->assertNotContains($this->slotAt(9)->toIso8601String(), array_column($slots, 'starts_at'));

        $this->doctor->scheduleExceptions()->create([
            'date' => $this->bookingDay->addDay()->toDateString(), 'is_day_off' => true, 'reason' => 'Leave',
        ]);

        $dayOffSlots = $this->getJson('/api/v1/availability?'.http_build_query([
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'date' => $this->bookingDay->addDay()->toDateString(),
        ]))->assertOk()->json('data.slots');

        $this->assertSame([], $dayOffSlots);
    }

    public function test_patient_can_book_and_is_notified(): void
    {
        Notification::fake();

        $this->actingAs($this->patient)
            ->postJson('/api/v1/appointments', $this->bookPayload())
            ->assertCreated()
            ->assertJsonPath('data.status', AppointmentStatus::Pending->value)
            ->assertJsonPath('data.price_snapshot', 900_000);

        Notification::assertSentTo($this->patient, AppointmentBooked::class);
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_double_booking_same_slot_is_rejected(): void
    {
        Notification::fake();
        $other = User::factory()->patient()->create();

        $this->actingAs($this->patient)->postJson('/api/v1/appointments', $this->bookPayload())->assertCreated();

        $this->actingAs($other)->postJson('/api/v1/appointments', $this->bookPayload())
            ->assertUnprocessable()->assertJsonValidationErrors('starts_at');

        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_overlapping_slot_is_rejected_but_adjacent_slot_is_allowed(): void
    {
        Notification::fake();
        $this->actingAs($this->patient)->postJson('/api/v1/appointments', $this->bookPayload())->assertCreated();

        // 09:15 overlaps the 09:00–09:30 appointment.
        $this->actingAs($this->patient)->postJson('/api/v1/appointments', $this->bookPayload([
            'starts_at' => $this->slotAt(9, 15)->toIso8601String(),
        ]))->assertUnprocessable();

        // 09:30 is adjacent and fine.
        $this->actingAs($this->patient)->postJson('/api/v1/appointments', $this->bookPayload([
            'starts_at' => $this->slotAt(9, 30)->toIso8601String(),
        ]))->assertCreated();
    }

    public function test_booking_outside_working_hours_is_rejected(): void
    {
        $this->actingAs($this->patient)->postJson('/api/v1/appointments', $this->bookPayload([
            'starts_at' => $this->slotAt(20)->toIso8601String(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('starts_at');
    }

    public function test_cancelled_slot_can_be_rebooked(): void
    {
        Notification::fake();
        $id = $this->actingAs($this->patient)
            ->postJson('/api/v1/appointments', $this->bookPayload())
            ->assertCreated()->json('data.id');

        $this->actingAs($this->patient)
            ->patchJson("/api/v1/appointments/{$id}/status", ['status' => 'cancelled'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->actingAs($this->patient)->postJson('/api/v1/appointments', $this->bookPayload())->assertCreated();
    }

    public function test_status_transition_rules_are_enforced(): void
    {
        Notification::fake();
        $id = $this->actingAs($this->patient)
            ->postJson('/api/v1/appointments', $this->bookPayload())
            ->assertCreated()->json('data.id');

        // pending -> completed is not a valid transition.
        $this->actingAs($this->receptionist)
            ->patchJson("/api/v1/appointments/{$id}/status", ['status' => 'completed'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        // Patients cannot confirm their own appointment.
        $this->actingAs($this->patient)
            ->patchJson("/api/v1/appointments/{$id}/status", ['status' => 'confirmed'])
            ->assertUnprocessable();

        // Happy path: pending -> confirmed -> completed.
        $this->actingAs($this->receptionist)
            ->patchJson("/api/v1/appointments/{$id}/status", ['status' => 'confirmed'])->assertOk();
        $this->actingAs($this->doctor)
            ->patchJson("/api/v1/appointments/{$id}/status", ['status' => 'completed'])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        // Terminal state cannot move again.
        $this->actingAs($this->admin)
            ->patchJson("/api/v1/appointments/{$id}/status", ['status' => 'cancelled'])
            ->assertUnprocessable();
    }

    public function test_patient_only_sees_own_appointments(): void
    {
        Notification::fake();
        $other = User::factory()->patient()->create();
        $this->actingAs($other)->postJson('/api/v1/appointments', $this->bookPayload())->assertCreated();

        $this->actingAs($this->patient)->getJson('/api/v1/appointments')
            ->assertOk()->assertJsonCount(0, 'data');

        $appointment = Appointment::first();
        $this->actingAs($this->patient)->getJson("/api/v1/appointments/{$appointment->id}")->assertForbidden();
        $this->actingAs($this->receptionist)->getJson('/api/v1/appointments')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_receptionist_can_book_on_behalf_of_patient(): void
    {
        Notification::fake();

        $this->actingAs($this->receptionist)->postJson('/api/v1/appointments', $this->bookPayload([
            'patient_id' => $this->patient->id,
        ]))->assertCreated()->assertJsonPath('data.patient.id', $this->patient->id);
    }
}
