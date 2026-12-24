<?php

namespace Tests\Feature;

use App\Enums\Role;

class AuthTest extends ClinicTestCase
{
    public function test_patient_can_register_and_receives_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Patient',
            'email' => 'new@example.test',
            'phone' => '09120001111',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.role', Role::Patient->value)
            ->assertJsonStructure(['data' => ['user', 'token']]);
    }

    public function test_user_can_login_and_fetch_profile_and_logout(): void
    {
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $this->patient->email,
            'password' => 'password',
        ])->assertOk();

        $token = $login->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.email', $this->patient->email);

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_login_rejects_wrong_password(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => $this->patient->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_patient_cannot_access_crm_or_admin_endpoints(): void
    {
        $this->actingAs($this->patient)->getJson('/api/v1/patients')->assertForbidden();
        $this->actingAs($this->patient)->getJson('/api/v1/admin/stats')->assertForbidden();
        $this->actingAs($this->patient)->postJson('/api/v1/services', [
            'name' => 'X', 'duration_minutes' => 30, 'price' => 1000,
        ])->assertForbidden();
    }

    public function test_staff_can_access_crm_and_only_admin_sees_stats(): void
    {
        $this->actingAs($this->receptionist)->getJson('/api/v1/patients')->assertOk();
        $this->actingAs($this->doctor)->getJson('/api/v1/patients')->assertOk();
        $this->actingAs($this->receptionist)->getJson('/api/v1/admin/stats')->assertForbidden();
        $this->actingAs($this->admin)->getJson('/api/v1/admin/stats')
            ->assertOk()->assertJsonStructure(['data' => ['appointments_by_status', 'revenue_paid']]);
    }

    public function test_doctor_can_write_visit_note_but_receptionist_cannot(): void
    {
        $payload = ['title' => 'Check-up', 'body' => 'All good.'];

        $this->actingAs($this->receptionist)
            ->postJson("/api/v1/patients/{$this->patient->id}/visit-notes", $payload)
            ->assertForbidden();

        $this->actingAs($this->doctor)
            ->postJson("/api/v1/patients/{$this->patient->id}/visit-notes", $payload)
            ->assertCreated()->assertJsonPath('data.title', 'Check-up');

        $this->actingAs($this->receptionist)
            ->getJson("/api/v1/patients/{$this->patient->id}/visit-notes")
            ->assertOk()->assertJsonCount(1, 'data');
    }
}
