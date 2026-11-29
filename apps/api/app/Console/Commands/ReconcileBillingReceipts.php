<?php

namespace App\Console\Commands;

use App\Domain\Billing\Services\BillingInvoiceService;
use App\Models\BillingSslcommerzPayment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Repair receipts after callbacks/activation succeeded but receipt write failed. */
final class ReconcileBillingReceipts extends Command
{
    protected $signature = 'billing:receipts:reconcile {--limit=100}';
    protected $description = 'Issue missing payment receipts from applied, verified SSLCOMMERZ fulfillments';

    public function handle(BillingInvoiceService $service): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('Limit must be from 1 to 1000.');
            return self::FAILURE;
        }
        $rows = BillingSslcommerzPayment::query()
            ->where('status', 'verified')
            ->whereHas('fulfillment', fn ($query) => $query->where('status', 'applied'))
            ->whereNotIn('id', DB::table('billing_invoices')->select('payment_id'))
            ->orderBy('id')->limit($limit)->get();
        $created = 0;
        $errors = 0;
        foreach ($rows as $payment) {
            try {
                if ($service->issueFromAppliedPayment($payment)) {
                    $created++;
                }
            } catch (Throwable $e) {
                report($e);
                $errors++;
                $this->warn('Receipt creation failed for payment ID ' . $payment->getKey());
            }
        }
        $this->info("Receipts issued: {$created}; errors: {$errors}");
        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
