<?php

namespace App\Services\Payments;

use App\Models\Payment;

/**
 * Payment gateway contract, shaped after ZarinPal's request/verify flow:
 * initiate() returns an authority + redirect URL, verify() confirms the
 * payment after the user returns from the gateway. Swap the bound
 * implementation in AppServiceProvider to go live.
 */
interface PaymentGateway
{
    /** @return array{authority: string, redirect_url: string} */
    public function initiate(Payment $payment): array;

    /** @return array{success: bool, ref_id: ?string, message: string} */
    public function verify(Payment $payment, array $callback): array;

    public function name(): string;
}
