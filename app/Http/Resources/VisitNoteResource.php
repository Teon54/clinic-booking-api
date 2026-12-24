<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VisitNoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'patient_id' => $this->patient_id, 'appointment_id' => $this->appointment_id,
            'doctor' => UserResource::make($this->whenLoaded('doctor')),
            'title' => $this->title, 'body' => $this->body,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
