<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Http\Controllers\Api\V1\Billing\Concerns\CustomerBilling;
use App\Http\Controllers\Controller;
use App\Models\BillingInvoice;
use App\Models\BillingSslcommerzPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspacePaymentsController extends Controller
{
    use CustomerBilling;

    public function index(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);

        $payments = BillingSslcommerzPayment::query()
            ->with(['price.plan', 'fulfillment'])
            ->where('workspace_id', $workspace->getKey())
            ->latest('id')
            ->paginate(15);

        $invoicedPaymentIds = BillingInvoice::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('payment_id', $payments->getCollection()->modelKeys())
            ->pluck('payment_id')
            ->all();

        return response()->json([
            'payments' => [
                'data' => $payments->getCollection()->map(
                    fn (BillingSslcommerzPayment $row): array => [
                        'transaction_id' => $row->tran_id,
                        'status' => $row->status,
                        'is_test' => (bool) $row->is_test,
                        'plan_name' => $row->price?->plan?->name,
                        'currency' => $row->currency,
                        'amount_minor' => $row->amount_minor,
                        'risk_level' => $row->risk_level,
                        'verified_at' => $row->verified_at?->toIso8601String(),
                        'fulfillment_status' => $this->fulfillmentStatus($row, $invoicedPaymentIds),
                        'created_at' => $row->created_at?->toIso8601String(),
                    ]
                )->values()->all(),
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'total' => $payments->total(),
                'per_page' => $payments->perPage(),
            ],
        ]);
    }

    /**
     * Derived the same way the fulfillment/receipt code treats a payment:
     * the fulfillment ledger is authoritative when present ('applied' or
     * 'held'); a verified payment with a receipt is applied; a verified
     * but risky payment is held; anything else reports the payment status
     * itself (pending, redirect_ready, failed, ...).
     */
    private function fulfillmentStatus(BillingSslcommerzPayment $payment, array $invoicedPaymentIds): string
    {
        if ($payment->fulfillment) {
            return $payment->fulfillment->status;
        }

        if (in_array($payment->getKey(), $invoicedPaymentIds, true)) {
            return 'applied';
        }

        if ($payment->status === 'verified' && (int) $payment->risk_level !== 0) {
            return 'held';
        }

        return $payment->status;
    }
}
