<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\SslCommerz\Services\SslCommerzSubscriptionActivationService;
use App\Domain\Billing\SslCommerz\Services\SslCommerzVerificationService;
use App\Http\Controllers\Controller;
use App\Models\BillingSslcommerzPayment;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Replace the prior callback controller with this version after code review.
 * No client input can grant access; only the persisted, verified low-risk
 * payment can be fulfilled. Duplicate callbacks are safe.
 */
class SslCommerzCallbackController extends Controller
{
    public function ipn(
        Request $request,
        SslCommerzVerificationService $verification,
        SslCommerzSubscriptionActivationService $activation
    ): Response {
        try {
            $result = $verification->process($request->all(), 'ipn');
            if (in_array($result, ['verified', 'duplicate'], true)) {
                $this->activateForTransaction($request, $activation);
            }

            return response(
                $result,
                in_array($result, ['verified', 'duplicate', 'risky'], true) ? 200 : 422
            );
        } catch (Throwable $e) {
            report($e);
            // A 503 allows the gateway to retry. The reconciliation command
            // independently recovers verified-but-unfulfilled payments.
            return response('Payment processing temporarily unavailable', 503);
        }
    }

    public function success(
        Request $request,
        SslCommerzVerificationService $verification,
        SslCommerzSubscriptionActivationService $activation
    ): Response {
        try {
            $result = $verification->process($request->all(), 'success');
            $fulfillment = in_array($result, ['verified', 'duplicate'], true)
                ? $this->activateForTransaction($request, $activation)
                : 'not_verified';
        } catch (Throwable $e) {
            report($e);
            $result = 'pending';
            $fulfillment = 'pending';
        }

        return response()->json([
            'payment_verification' => $result,
            'subscription_fulfillment' => $fulfillment,
            'message' => 'Check your subscription status. Browser return alone is not proof of payment.',
        ]);
    }

    public function fail(): Response
    {
        return response()->json(['message' => 'Payment not confirmed. Please check billing status.']);
    }

    public function cancel(): Response
    {
        return response()->json(['message' => 'Checkout canceled or not confirmed.']);
    }

    private function activateForTransaction(
        Request $request,
        SslCommerzSubscriptionActivationService $activation
    ): string {
        $tranId = $request->input('tran_id');
        if (!is_string($tranId) || $tranId === '') {
            return 'not_verified';
        }

        $payment = BillingSslcommerzPayment::query()
            ->where('tran_id', $tranId)
            ->first();

        return $payment
            ? $activation->activateVerified($payment)
            : 'not_verified';
    }
}
