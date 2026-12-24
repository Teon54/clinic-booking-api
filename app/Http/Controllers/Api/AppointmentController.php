<?php

namespace App\Http\Controllers\Api;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAppointmentRequest;
use App\Http\Requests\UpdateAppointmentStatusRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    public function __construct(private readonly BookingService $booking) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $appointments = Appointment::query()
            ->with(['patient', 'doctor.doctorProfile', 'service', 'latestPayment'])
            // Patients see only their own, doctors only theirs; admin/receptionist see all.
            ->when($user->role === Role::Patient, fn ($q) => $q->where('patient_id', $user->id))
            ->when($user->role === Role::Doctor, fn ($q) => $q->where('doctor_id', $user->id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('doctor_id'), fn ($q) => $q->where('doctor_id', $request->integer('doctor_id')))
            ->when($request->filled('patient_id'), fn ($q) => $q->where('patient_id', $request->integer('patient_id')))
            ->when($request->filled('date'), fn ($q) => $q->whereDate('starts_at', $request->string('date')))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('patient', fn ($p) => $p->where('name', 'like', '%'.$request->string('search').'%')))
            ->orderBy('starts_at')
            ->paginate(min($request->integer('per_page', 15), 100));

        return AppointmentResource::collection($appointments);
    }

    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        $user = $request->user();

        $patient = $user->isStaff() && $request->filled('patient_id')
            ? User::findOrFail($request->integer('patient_id'))
            : $user;

        abort_if($patient->role !== Role::Patient, 422, 'Appointments can only be booked for patients.');

        $appointment = $this->booking->book(
            patient: $patient,
            doctor: User::findOrFail($request->integer('doctor_id')),
            service: Service::findOrFail($request->integer('service_id')),
            startsAt: CarbonImmutable::parse($request->validated('starts_at')),
            notes: $request->validated('notes'),
        );

        return AppointmentResource::make($appointment)->response()->setStatusCode(201);
    }

    public function show(Request $request, Appointment $appointment): AppointmentResource
    {
        $this->authorize('view', $appointment);

        return AppointmentResource::make(
            $appointment->load(['patient', 'doctor.doctorProfile', 'service', 'latestPayment'])
        );
    }

    public function updateStatus(UpdateAppointmentStatusRequest $request, Appointment $appointment): AppointmentResource
    {
        $this->authorize('updateStatus', $appointment);
        $target = AppointmentStatus::from($request->validated('status'));

        if ($request->user()->role === Role::Patient && $target !== AppointmentStatus::Cancelled) {
            throw ValidationException::withMessages([
                'status' => 'Patients can only cancel their appointment.',
            ]);
        }

        return AppointmentResource::make($this->booking->transition($appointment, $target));
    }
}
