<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Computes free booking slots for a doctor on a given date.
 *
 * Working windows come from the weekly schedule, optionally overridden by a
 * date exception (day off or custom hours). Slots are generated in steps of
 * the service duration and any slot overlapping an occupied appointment is
 * removed. Results are cached, and every write that can change the slot list
 * invalidates them: BookingService bumps a per-doctor/day version key on
 * booking/cancellation, replacing the weekly schedule bumps a per-doctor
 * schedule version, and the service duration is part of the cache key, so
 * stale availability is never served after any of those changes.
 */
class AvailabilityService
{
    /** @return list<array{starts_at: string, ends_at: string}> */
    public function slotsFor(User $doctor, Service $service, CarbonImmutable $date): array
    {
        $version = (int) Cache::get($this->versionKey($doctor, $date), 1);
        $scheduleVersion = (int) Cache::get($this->scheduleVersionKey($doctor->id), 1);
        // Duration is in the key: changing it orphans entries computed with
        // the old slot length instead of serving them until they expire.
        $key = "availability:{$doctor->id}:{$service->id}:{$service->duration_minutes}:{$date->toDateString()}:s{$scheduleVersion}:v{$version}";

        return Cache::remember($key, now()->addMinutes(5), fn () => $this->compute($doctor, $service, $date));
    }

    public function invalidate(User|int $doctor, CarbonImmutable $date): void
    {
        $doctorId = $doctor instanceof User ? $doctor->id : $doctor;
        $key = "availability-version:{$doctorId}:{$date->toDateString()}";
        // Cache::increment needs an existing numeric value on some stores.
        Cache::add($key, 1, now()->addDay());
        Cache::increment($key);
    }

    /**
     * Invalidate cached availability for every date of a doctor. Used when
     * the weekly schedule is replaced, which can change any future day —
     * unlike a booking or a date exception, which only affect one day.
     */
    public function invalidateSchedule(User|int $doctor): void
    {
        $doctorId = $doctor instanceof User ? $doctor->id : $doctor;
        $key = $this->scheduleVersionKey($doctorId);
        Cache::add($key, 1, now()->addDays(30));
        Cache::increment($key);
    }

    private function versionKey(User $doctor, CarbonImmutable $date): string
    {
        return "availability-version:{$doctor->id}:{$date->toDateString()}";
    }

    private function scheduleVersionKey(int $doctorId): string
    {
        return "availability-schedule-version:{$doctorId}";
    }

    /** @return list<array{starts_at: string, ends_at: string}> */
    private function compute(User $doctor, Service $service, CarbonImmutable $date): array
    {
        $windows = $this->windowsFor($doctor, $date);
        if ($windows === []) {
            return [];
        }

        $booked = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->whereIn('status', [
                AppointmentStatus::Pending->value,
                AppointmentStatus::Confirmed->value,
                AppointmentStatus::Completed->value,
            ])
            ->where('starts_at', '<', $date->endOfDay())
            ->where('ends_at', '>', $date->startOfDay())
            ->get(['starts_at', 'ends_at']);

        $slots = [];
        $now = CarbonImmutable::now();

        foreach ($windows as [$windowStart, $windowEnd]) {
            $cursor = $windowStart;
            while ($cursor->addMinutes($service->duration_minutes)->lte($windowEnd)) {
                $slotEnd = $cursor->addMinutes($service->duration_minutes);

                $overlaps = $booked->contains(
                    fn (Appointment $a) => $cursor->lt($a->ends_at) && $slotEnd->gt($a->starts_at)
                );

                if (! $overlaps && $cursor->gt($now)) {
                    $slots[] = [
                        'starts_at' => $cursor->toIso8601String(),
                        'ends_at' => $slotEnd->toIso8601String(),
                    ];
                }
                $cursor = $slotEnd;
            }
        }

        return $slots;
    }

    /** @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> */
    public function windowsFor(User $doctor, CarbonImmutable $date): array
    {
        $exception = ScheduleException::query()
            ->where('doctor_id', $doctor->id)
            ->whereDate('date', $date->toDateString())
            ->first();

        if ($exception) {
            if ($exception->is_day_off || ! $exception->start_time || ! $exception->end_time) {
                return [];
            }

            return [[
                $date->setTimeFromTimeString($exception->start_time),
                $date->setTimeFromTimeString($exception->end_time),
            ]];
        }

        return WorkingSchedule::query()
            ->where('doctor_id', $doctor->id)
            ->where('weekday', $date->dayOfWeekIso)
            ->orderBy('start_time')
            ->get()
            ->map(fn (WorkingSchedule $s) => [
                $date->setTimeFromTimeString($s->start_time),
                $date->setTimeFromTimeString($s->end_time),
            ])
            ->all();
    }

    /** Is [startsAt, endsAt) fully inside a working window for that day? */
    public function isWithinWorkingHours(User $doctor, CarbonImmutable $startsAt, CarbonImmutable $endsAt): bool
    {
        foreach ($this->windowsFor($doctor, $startsAt->startOfDay()) as [$start, $end]) {
            if ($startsAt->gte($start) && $endsAt->lte($end)) {
                return true;
            }
        }

        return false;
    }
}
