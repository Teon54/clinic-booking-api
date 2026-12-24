<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ServiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return ServiceResource::collection(
            Service::query()
                ->when(! $request->user()?->isAdmin(), fn ($q) => $q->where('is_active', true))
                ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->string('search').'%'))
                ->orderBy('name')
                ->paginate(min($request->integer('per_page', 15), 100))
        );
    }

    public function show(Service $service): ServiceResource
    {
        return ServiceResource::make($service);
    }

    public function store(StoreServiceRequest $request): JsonResponse
    {
        return ServiceResource::make(Service::create($request->validated()))
            ->response()->setStatusCode(201);
    }

    public function update(StoreServiceRequest $request, Service $service): ServiceResource
    {
        $service->update($request->validated());

        return ServiceResource::make($service);
    }

    public function destroy(Service $service): JsonResponse
    {
        $service->update(['is_active' => false]);

        return response()->json(['message' => 'Service deactivated.']);
    }
}
