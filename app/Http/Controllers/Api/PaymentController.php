<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\Appointment;
use App\Models\Payment;
use App\Services\Payments\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function initiate(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('view', $appointment);

        if ($appointment->payments()->where('status', PaymentStatus::Paid)->exists()) {
            throw ValidationException::withMessages(['appointment' => 'This appointment is already paid.']);
        }

        $payment = $appointment->payments()->create([
            'amount' => $appointment->price_snapshot,
            'status' => PaymentStatus::Pending,
            'gateway' => $this->gateway->name(),
        ]);

        $result = $this->gateway->initiate($payment);
        $payment->update(['authority' => $result['authority']]);

        return response()->json(['data' => [
            'payment' => PaymentResource::make($payment->refresh()),
            'redirect_url' => $result['redirect_url'],
        ]], 201);
    }

    /**
     * Gateway callback. In production this is hit by the gateway redirect;
     * with the fake driver it can be called directly (see README).
     */
    public function verify(Request $request, Payment $payment): JsonResponse
    {
        if ($payment->status === PaymentStatus::Paid) {
            return response()->json(['data' => PaymentResource::make($payment), 'message' => 'Already verified.']);
        }

        $result = $this->gateway->verify($payment, $request->all());

        $payment->update([
            'status' => $result['success'] ? PaymentStatus::Paid : PaymentStatus::Failed,
            'ref_id' => $result['ref_id'],
            'paid_at' => $result['success'] ? now() : null,
            'meta' => ['callback' => $request->except(['token']), 'message' => $result['message']],
        ]);

        return response()->json([
            'data' => PaymentResource::make($payment->refresh()),
            'message' => $result['message'],
        ], $result['success'] ? 200 : 422);
    }
}
