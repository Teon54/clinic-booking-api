<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVisitNoteRequest;
use App\Http\Resources\AppointmentResource;
use App\Http\Resources\UserResource;
use App\Http\Resources\VisitNoteResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * CRM endpoints. Staff-only (route middleware); patients never see other
 * patients' profiles or clinical notes.
 */
class PatientController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $patients = User::query()
            ->where('role', Role::Patient)
            ->withCount('appointmentsAsPatient')
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q) use ($request) {
                $term = '%'.$request->string('search').'%';
                $q->where('name', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('email', 'like', $term);
            }))
            ->orderBy('name')
            ->paginate(min($request->integer('per_page', 15), 100));

        return UserResource::collection($patients);
    }

    public function show(Request $request, User $patient): JsonResponse
    {
        abort_unless($patient->role === Role::Patient, 404);

        $patient->load([
            'appointmentsAsPatient' => fn ($q) => $q->with(['doctor', 'service', 'latestPayment'])->latest('starts_at')->limit(20),
        ]);

        return response()->json(['data' => [
            'patient' => UserResource::make($patient),
            'recent_appointments' => AppointmentResource::collection($patient->appointmentsAsPatient),
        ]]);
    }

    public function visitNotes(User $patient): AnonymousResourceCollection
    {
        abort_unless($patient->role === Role::Patient, 404);

        return VisitNoteResource::collection(
            $patient->visitNotes()->with('doctor')->latest()->paginate(20)
        );
    }

    public function storeVisitNote(StoreVisitNoteRequest $request, User $patient): JsonResponse
    {
        abort_unless($patient->role === Role::Patient, 404);

        // Clinical notes are written by doctors (or admin); receptionists can read.
        abort_unless(in_array($request->user()->role, [Role::Doctor, Role::Admin], true), 403);

        $note = $patient->visitNotes()->create([
            ...$request->validated(),
            'doctor_id' => $request->user()->id,
        ]);

        return VisitNoteResource::make($note->load('doctor'))->response()->setStatusCode(201);
    }
}
