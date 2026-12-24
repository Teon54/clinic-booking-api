<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDoctorRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class DoctorController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $doctors = User::query()
            ->where('role', Role::Doctor)
            ->with(['doctorProfile', 'services'])
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q) use ($request) {
                $term = '%'.$request->string('search').'%';
                $q->where('name', 'like', $term)
                    ->orWhereHas('doctorProfile', fn ($p) => $p->where('specialty', 'like', $term));
            }))
            ->when($request->filled('service_id'), fn ($q) => $q->whereHas('services', fn ($s) => $s->whereKey($request->integer('service_id'))))
            ->orderBy('name')
            ->paginate(min($request->integer('per_page', 15), 100));

        return UserResource::collection($doctors);
    }

    public function show(User $doctor): UserResource
    {
        abort_unless($doctor->role === Role::Doctor, 404);

        return UserResource::make($doctor->load(['doctorProfile', 'services', 'workingSchedules']));
    }

    public function store(StoreDoctorRequest $request): JsonResponse
    {
        $doctor = DB::transaction(function () use ($request) {
            $doctor = User::create([
                ...$request->safe()->only(['name', 'email', 'phone', 'password']),
                'role' => Role::Doctor,
            ]);
            $doctor->doctorProfile()->create($request->safe()->only(['specialty', 'bio']));
            $doctor->services()->sync($request->validated('service_ids', []));

            return $doctor;
        });

        return UserResource::make($doctor->load(['doctorProfile', 'services']))
            ->response()->setStatusCode(201);
    }
}
