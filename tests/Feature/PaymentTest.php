<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

class PaymentTest extends ClinicTestCase
{
    private function bookedAppointmentId(): int
    {
        Notification::fake();

        return $this->actingAs($this->patient)
            ->postJson('/api/v1/appointments', $this->bookPayload())
            ->assertCreated()->json('data.id');
    }

    public function test_payment_flow_with_fake_gateway(): void
    {
        $appointmentId = $this->bookedAppointmentId();

        $initiate = $this->actingAs($this->patient)
            ->postJson("/api/v1/appointments/{$appointmentId}/payments")
            ->assertCreated()
            ->assertJsonPath('data.payment.status', PaymentStatus::Pending->value)
            ->assertJsonPath('data.payment.amount', 900_000);

        $paymentId = $initiate->json('data.payment.id');
        $authority = $initiate->json('data.payment.authority');
        $this->assertNotEmpty($initiate->json('data.redirect_url'));

        $this->getJson("/api/v1/payments/{$paymentId}/verify?authority={$authority}&status=ok")
            ->assertOk()
            ->assertJsonPath('data.status', PaymentStatus::Paid->value)
            ->assertJsonPath('data.ref_id', fn ($ref) => ! empty($ref));

        // Paying twice is rejected; verifying twice is idempotent.
        $this->actingAs($this->patient)
            ->postJson("/api/v1/appointments/{$appointmentId}/payments")
            ->assertUnprocessable();
        $this->getJson("/api/v1/payments/{$paymentId}/verify?authority={$authority}&status=ok")
            ->assertOk()->assertJsonPath('data.status', PaymentStatus::Paid->value);
    }

    public function test_failed_gateway_callback_marks_payment_failed(): void
    {
        $appointmentId = $this->bookedAppointmentId();

        $initiate = $this->actingAs($this->patient)
            ->postJson("/api/v1/appointments/{$appointmentId}/payments")->assertCreated();
        $paymentId = $initiate->json('data.payment.id');
        $authority = $initiate->json('data.payment.authority');

        $this->getJson("/api/v1/payments/{$paymentId}/verify?authority={$authority}&status=failed")
            ->assertUnprocessable()
            ->assertJsonPath('data.status', PaymentStatus::Failed->value);
    }

    public function test_other_patient_cannot_pay_for_someone_elses_appointment(): void
    {
        $appointmentId = $this->bookedAppointmentId();
        $other = User::factory()->patient()->create();

        $this->actingAs($other)
            ->postJson("/api/v1/appointments/{$appointmentId}/payments")
            ->assertForbidden();
    }
}
