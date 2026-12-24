<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'patient' => UserResource::make($this->whenLoaded('patient')),
            'doctor' => UserResource::make($this->whenLoaded('doctor')),
            'service' => ServiceResource::make($this->whenLoaded('service')),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'status' => $this->status->value,
            'price_snapshot' => $this->price_snapshot,
            'notes' => $this->notes,
            'latest_payment' => PaymentResource::make($this->whenLoaded('latestPayment')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
