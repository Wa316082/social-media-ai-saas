<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingInvoice;
use App\Models\BillingSslcommerzPayment;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceBillingHistoryController extends Controller
{
    /** Workspace-owned billing data. Never disclose gateway session keys or sensitive callback payloads. */
    public function index(Request $request, string $workspacePublicId): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);
        $latest = WorkspaceSubscription::query()->with('plan')
            ->where('workspace_id', $workspace->getKey())->latest('id')->first();
        $payments = BillingSslcommerzPayment::query()
            ->where('workspace_id', $workspace->getKey())->latest('id')->paginate(15);
        $invoices = BillingInvoice::query()->with('payment')
            ->where('workspace_id', $workspace->getKey())->latest('paid_at')->paginate(15, ['*'], 'invoices_page');

        return response()->json([
            'subscription' => $latest ? [
                'reference' => $latest->public_id,
                'plan' => $latest->plan?->name,
                'status' => $latest->status->value,
                'currency' => $latest->currency,
                'amount_minor' => $latest->amount_minor,
                'billing_interval' => $latest->billing_interval->value,
                'period_ends_at' => $latest->current_period_ends_at?->toIso8601String(),
                'cancel_at_period_end' => $latest->cancel_at_period_end,
            ] : null,
            'payments' => [
                'data' => $payments->getCollection()->map(fn ($row): array => [
                    'transaction_id' => $row->tran_id,
                    'status' => $row->status,
                    'is_test' => (bool) $row->is_test,
                    'currency' => $row->currency,
                    'amount_minor' => $row->amount_minor,
                    'created_at' => $row->created_at?->toIso8601String(),
                ])->values()->all(),
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
            ],
            'receipts' => [
                'data' => $invoices->getCollection()->map(fn (BillingInvoice $row): array => [
                    'number' => $row->invoice_number,
                    'type' => $row->document_type,
                    'currency' => $row->currency,
                    'amount_minor' => $row->amount_minor,
                    'is_test' => (bool) $row->payment?->is_test,
                    'paid_at' => $row->paid_at->toIso8601String(),
                ])->values()->all(),
                'current_page' => $invoices->currentPage(),
                'last_page' => $invoices->lastPage(),
            ],
        ]);
    }

    public function receipt(Request $request, string $workspacePublicId, string $invoiceNumber): JsonResponse
    {
        $workspace = $this->ownedWorkspace($request, $workspacePublicId);
        $invoice = BillingInvoice::query()->with('payment')
            ->where('workspace_id', $workspace->getKey())
            ->where('invoice_number', $invoiceNumber)->firstOrFail();
        return response()->json([
            'number' => $invoice->invoice_number,
            'type' => $invoice->document_type,
            'label' => 'Payment receipt — not a tax invoice',
            'merchant_name' => $invoice->merchant_name,
            'workspace_name' => $invoice->workspace_name,
            'plan_name' => $invoice->plan_name,
            'buyer_email' => $invoice->buyer_email,
            'currency' => $invoice->currency,
            'amount_minor' => $invoice->amount_minor,
            'is_test' => (bool) $invoice->payment?->is_test,
            'period_starts_at' => $invoice->period_starts_at->toIso8601String(),
            'period_ends_at' => $invoice->period_ends_at->toIso8601String(),
            'paid_at' => $invoice->paid_at->toIso8601String(),
        ]);
    }

    private function ownedWorkspace(Request $request, string $publicId): Workspace
    {
        $workspace = Workspace::query()->where('public_id', $publicId)->firstOrFail();
        abort_unless((int) $workspace->owner_id === (int) $request->user()->getKey(), 403);
        return $workspace;
    }
}
