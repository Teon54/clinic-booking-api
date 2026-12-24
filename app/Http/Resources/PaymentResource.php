<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'appointment_id' => $this->appointment_id, 'amount' => $this->amount,
            'status' => $this->status->value, 'gateway' => $this->gateway, 'authority' => $this->authority,
            'ref_id' => $this->ref_id, 'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
