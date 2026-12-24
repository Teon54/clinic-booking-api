<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DoctorProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'specialty' => $this->specialty, 'bio' => $this->bio, 'is_active' => $this->is_active,
        ];
    }
}
