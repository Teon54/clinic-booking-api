<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    public function view(User $user, Appointment $appointment): bool
    {
        return $user->isAdmin()
            || $user->role === Role::Receptionist
            || $appointment->patient_id === $user->id
            || $appointment->doctor_id === $user->id;
    }

    public function updateStatus(User $user, Appointment $appointment): bool
    {
        // Patients may only cancel their own appointment (enforced in controller);
        // staff manage the full lifecycle.
        return $this->view($user, $appointment);
    }
}
