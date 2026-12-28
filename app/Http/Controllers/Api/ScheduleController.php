<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreScheduleExceptionRequest;
use App\Http\Requests\StoreScheduleRequest;
use App\Models\User;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ScheduleController extends Controller
{
    public function __construct(private readonly AvailabilityService $availability) {}

    public function index(User $doctor): JsonResponse
    {
        abort_unless($doctor->role === Role::Doctor, 404);

        return response()->json(['data' => [
            'working_schedules' => $doctor->workingSchedules()->orderBy('weekday')->orderBy('start_time')->get(),
            'exceptions' => $doctor->scheduleExceptions()->orderBy('date')->get(),
        ]]);
    }

    /** Replace the doctor's whole weekly schedule atomically. */
    public function store(StoreScheduleRequest $request, User $doctor): JsonResponse
    {
        abort_unless($doctor->role === Role::Doctor, 404);

        DB::transaction(function () use ($request, $doctor) {
            $doctor->workingSchedules()->delete();
            foreach ($request->validated('schedules') as $row) {
                $doctor->workingSchedules()->create($row);
            }
        });

        $this->availability->invalidateSchedule($doctor);

        return $this->index($doctor);
    }

    public function storeException(StoreScheduleExceptionRequest $request, User $doctor): JsonResponse
    {
        abort_unless($doctor->role === Role::Doctor, 404);

        $exception = $doctor->scheduleExceptions()->updateOrCreate(
            ['date' => $request->validated('date')],
            [
                'is_day_off' => $request->boolean('is_day_off', true),
                'start_time' => $request->validated('start_time'),
                'end_time' => $request->validated('end_time'),
                'reason' => $request->validated('reason'),
            ]
        );

        $this->availability->invalidate($doctor, CarbonImmutable::parse($exception->date));

        return response()->json(['data' => $exception], 201);
    }
}
