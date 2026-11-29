<?php

namespace App\Console\Commands;

use App\Domain\Billing\SslCommerz\Services\SslCommerzSubscriptionActivationService;
use App\Models\BillingSslcommerzPayment;
use Illuminate\Console\Command;
use Throwable;

/**
 * Recovery operation for verified payments when callbacks succeeded but the
 * fulfillment step failed (or worker/server crashed). Safe to rerun.
 */
class ReconcileVerifiedSslCommerzPayments extends Command
{
    protected $signature = 'billing:sslcommerz:reconcile-verified {--limit=100 : Maximum payments to inspect}';
    protected $description = 'Fulfill verified SSLCOMMERZ payments missing a fulfillment ledger record';

    public function handle(SslCommerzSubscriptionActivationService $service): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('The limit must be an integer from 1 to 1000.');
            return self::FAILURE;
        }

        $payments = BillingSslcommerzPayment::query()
            ->where('status', 'verified')
            ->whereDoesntHave('fulfillment')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $counts = ['activated' => 0, 'already_activated' => 0, 'held' => 0, 'not_verified' => 0, 'errors' => 0];
        foreach ($payments as $payment) {
            try {
                $outcome = $service->activateVerified($payment);
                $counts[$outcome]++;
            } catch (Throwable $e) {
                report($e);
                $counts['errors']++;
                $this->warn('Unable to fulfill verified payment ID ' . $payment->getKey());
            }
        }

        foreach ($counts as $outcome => $count) {
            $this->line("{$outcome}: {$count}");
        }
        return $counts['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
