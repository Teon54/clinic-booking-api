<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Jobs\SendAppointmentReminder;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use App\Notifications\AppointmentBooked;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Booking writes. Double-booking is prevented in three layers:
 *  1. a transaction that locks the doctor row, serialising concurrent bookings;
 *  2. an overlap check against occupied appointments inside that transaction;
 *  3. a unique index on appointments.active_slot_key as the final guard.
 */
class BookingService
{
    public function __construct(private readonly AvailabilityService $availability) {}

    public function book(User $patient, User $doctor, Service $service, CarbonImmutable $startsAt, ?string $notes = null): Appointment
    {
        $endsAt = $startsAt->addMinutes($service->duration_minutes);

        if ($startsAt->lte(CarbonImmutable::now())) {
            throw ValidationException::withMessages(['starts_at' => 'Appointment must be in the future.']);
        }

        if (! $doctor->services()->whereKey($service->id)->exists()) {
            throw ValidationException::withMessages(['service_id' => 'This doctor does not offer the selected service.']);
        }

        if (! $this->availability->isWithinWorkingHours($doctor, $startsAt, $endsAt)) {
            throw ValidationException::withMessages(['starts_at' => 'Selected time is outside the doctor\'s working hours.']);
        }

        $appointment = DB::transaction(function () use ($patient, $doctor, $service, $startsAt, $endsAt, $notes) {
            // Serialise bookings per doctor.
            User::query()->whereKey($doctor->id)->lockForUpdate()->first();

            $overlap = Appointment::query()
                ->where('doctor_id', $doctor->id)
                ->whereIn('status', [
                    AppointmentStatus::Pending->value,
                    AppointmentStatus::Confirmed->value,
                    AppointmentStatus::Completed->value,
                ])
                ->where('starts_at', '<', $endsAt)
                ->where('ends_at', '>', $startsAt)
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages(['starts_at' => 'This slot has just been taken. Please pick another time.']);
            }

            return Appointment::create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'service_id' => $service->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => AppointmentStatus::Pending,
                'price_snapshot' => $service->price,
                'notes' => $notes,
                'active_slot_key' => Appointment::slotKey($doctor->id, $startsAt),
            ]);
        });

        $this->availability->invalidate($doctor, $startsAt->startOfDay());
        $patient->notify(new AppointmentBooked($appointment));

        $reminderAt = $startsAt->subDay();
        if ($reminderAt->isFuture()) {
            SendAppointmentReminder::dispatch($appointment->id)->delay($reminderAt);
        }

        return $appointment->load(['patient', 'doctor.doctorProfile', 'service']);
    }

    public function transition(Appointment $appointment, AppointmentStatus $target): Appointment
    {
        if (! $appointment->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => "Cannot move an appointment from {$appointment->status->value} to {$target->value}.",
            ]);
        }

        if ($target === AppointmentStatus::Cancelled && $appointment->starts_at->isPast()) {
            throw ValidationException::withMessages([
                'status' => 'An appointment that has already started cannot be cancelled.',
            ]);
        }

        $appointment->status = $target;
        if (! $target->occupiesSlot()) {
            $appointment->active_slot_key = null;
        }
        $appointment->save();

        $this->availability->invalidate(
            $appointment->doctor_id,
            CarbonImmutable::parse($appointment->starts_at)->startOfDay()
        );

        if ($target === AppointmentStatus::Confirmed) {
            $appointment->patient->notify(new AppointmentBooked($appointment, confirmed: true));
        }

        return $appointment->refresh()->load(['patient', 'doctor.doctorProfile', 'service']);
    }
}
