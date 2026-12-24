<?php

namespace App\Jobs;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Notifications\AppointmentReminder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Dispatched with a delay (24h before the appointment) at booking time.
 * Re-checks status at run time so cancelled appointments get no reminder.
 */
class SendAppointmentReminder implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $appointmentId) {}

    public function handle(): void
    {
        $appointment = Appointment::with(['patient', 'doctor', 'service'])->find($this->appointmentId);

        if (! $appointment || ! in_array($appointment->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)) {
            return;
        }

        $appointment->patient->notify(new AppointmentReminder($appointment));
    }
}
