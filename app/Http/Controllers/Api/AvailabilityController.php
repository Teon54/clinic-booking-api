<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\User;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AvailabilityController extends Controller
{
    public function __construct(private readonly AvailabilityService $availability) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'doctor_id' => ['required', 'integer', 'exists:users,id'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $doctor = User::findOrFail($data['doctor_id']);
        abort_unless($doctor->role === Role::Doctor, 404);
        $service = Service::findOrFail($data['service_id']);
        $date = CarbonImmutable::parse($data['date'])->startOfDay();

        return response()->json(['data' => [
            'doctor_id' => $doctor->id,
            'service_id' => $service->id,
            'date' => $date->toDateString(),
            'slots' => $this->availability->slotsFor($doctor, $service, $date),
        ]]);
    }
}
