<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\SslCommerz\Services\SslCommerzPaymentFinalizer;
use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Models\BillingSslcommerzFulfillment;
use App\Models\BillingSslcommerzPayment;
use App\Models\WorkspaceSubscription;
use App\Support\TestPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dev-only test payment (Module 8). Completes a checkout without the
 * gateway and without real money, through the SAME fulfillment chain the
 * IPN uses (SslCommerzPaymentFinalizer::activateVerified).
 *
 * Fail closed: when test mode is off — flag false, or APP_ENV anything
 * other than local/testing — this endpoint answers 404 as if it did not
 * exist. It never touches SslCommerzVerificationService, ipn(), success()
 * or the gateway client, and it can never re-mark a payment the real
 * gateway already verified.
 */
final class TestPaymentController extends Controller
{
    use CustomerBilling;

    public function __invoke(
        Request $request,
        string $workspacePublicId,
        SslCommerzPaymentFinalizer $finalizer
    ): JsonResponse {
        abort_unless(TestPayments::enabled(), 404);

        $data = $request->validate([
            'transaction_id' => ['required', 'string', 'max:30'],
        ]);

        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        // Scoped to this workspace: a tran_id from another workspace is a
        // 404, never a leak of cross-workspace existence.
        $payment = BillingSslcommerzPayment::query()
            ->where('tran_id', $data['transaction_id'])
            ->where('workspace_id', $workspace->getKey())
            ->first();
        abort_unless($payment !== null, 404);

        // Only the owner who started the checkout may test-pay it.
        abort_unless((int) $payment->initiated_by === (int) $request->user()->getKey(), 403);

        $outcome = DB::transaction(function () use ($payment, $finalizer): string {
            $locked = BillingSslcommerzPayment::query()->lockForUpdate()
                ->findOrFail($payment->getKey());

            // Idempotent: a fulfillment already exists — return its state,
            // never a second term or receipt.
            $existing = BillingSslcommerzFulfillment::query()
                ->where('payment_id', $locked->getKey())
                ->first();
            if ($existing !== null) {
                return $existing->status === 'applied' ? 'already_activated' : 'held';
            }

            // Only an unfinished checkout may be test-paid. A payment the
            // real gateway already verified (or failed) is never re-marked.
            if (!in_array($locked->status, ['pending', 'redirect_ready'], true)) {
                throw ValidationException::withMessages([
                    'transaction_id' => ['This payment can no longer be test-paid.'],
                ]);
            }

            // Mark the payment exactly as gateway verification would: verified,
            // zero risk, verification id present. The Finalizer then runs the
            // same fulfillment chain as the IPN (activation or renewal,
            // plus receipt) and refuses anything not verified.
            $locked->forceFill([
                'is_test' => true,
                'status' => 'verified',
                'risk_level' => 0,
                'verified_at' => now(),
                'validation_id' => 'TEST-' . $locked->tran_id,
                'bank_transaction_id' => 'TEST-' . $locked->tran_id,
            ])->save();

            return $finalizer->activateVerified($locked->fresh());
        }, attempts: 3);

        $payment->refresh();
        $latest = WorkspaceSubscription::query()
            ->with(['plan', 'planPrice', 'entitlements'])
            ->where('workspace_id', $workspace->getKey())
            ->latest('id')
            ->first();

        return response()->json([
            'transaction_id' => $payment->tran_id,
            'status' => $payment->status,
            'is_test' => (bool) $payment->is_test,
            'fulfillment_status' => match ($outcome) {
                'activated', 'already_activated' => 'applied',
                'held' => 'held',
                default => $outcome,
            },
            'fulfillment' => $outcome,
            'subscription' => $latest
                ? $this->subscriptionData($latest, $this->trialAvailable($workspace))
                : null,
            'trial_available' => $this->trialAvailable($workspace),
        ]);
    }
}
