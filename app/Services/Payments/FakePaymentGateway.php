<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Support\Str;

/**
 * Local/demo driver. It never talks to a real gateway: initiate() fabricates
 * an authority and verify() succeeds unless the callback carries
 * status=failed, which lets the whole flow be exercised in tests and demos.
 */
class FakePaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function initiate(Payment $payment): array
    {
        $authority = 'FAKE-'.Str::upper(Str::random(16));

        return [
            'authority' => $authority,
            'redirect_url' => url("/api/v1/payments/{$payment->id}/verify?authority={$authority}&status=ok"),
        ];
    }

    public function verify(Payment $payment, array $callback): array
    {
        if (($callback['authority'] ?? null) !== $payment->authority) {
            return ['success' => false, 'ref_id' => null, 'message' => 'Authority mismatch.'];
        }

        if (($callback['status'] ?? 'ok') !== 'ok') {
            return ['success' => false, 'ref_id' => null, 'message' => 'Payment was cancelled or failed at the gateway.'];
        }

        return [
            'success' => true,
            'ref_id' => 'REF-'.Str::upper(Str::random(10)),
            'message' => 'Payment verified (fake gateway).',
        ];
    }
}
