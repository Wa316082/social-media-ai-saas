<?php

namespace App\Console\Commands;

use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\WorkspaceSubscription;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Daily one-time checkout reminders. No auto-debit authorization is presumed. */
final class SendSubscriptionRenewalReminders extends Command
{
    protected $signature = 'billing:subscriptions:remind {--dry-run}';
    protected $description = 'Email paid workspace owners near the end of their billing term';

    public function handle(): int
    {
        $daysList = config('saas_renewals.reminder_days', [7, 1]);
        $eligible = WorkspaceSubscription::query()
            ->where('provider', 'sslcommerz')
            ->where('source', 'provider')
            ->where('status', WorkspaceSubscriptionStatus::Active->value)
            ->where('cancel_at_period_end', false)
            ->whereNotNull('current_period_ends_at')
            ->with('workspace')
            ->get();
        $sent = 0;
        $errors = 0;
        foreach ($eligible as $sub) {
            if (!$sub->workspace || !$sub->current_period_ends_at) {
                continue;
            }
            $owner = User::query()->find($sub->workspace->owner_id);
            if (!$owner || !$owner->email) {
                continue;
            }
            foreach ($daysList as $days) {
                $days = (int) $days;
                $dueDate = now()->startOfDay()->addDays($days)->toDateString();
                if ($sub->current_period_ends_at->toDateString() !== $dueDate) {
                    continue;
                }
                $exists = DB::table('billing_renewal_reminders')
                    ->where('subscription_id', $sub->getKey())
                    ->where('period_ends_at', $sub->current_period_ends_at)
                    ->where('days_before', $days)->exists();
                if ($exists) {
                    continue;
                }
                if ($this->option('dry-run')) {
                    $this->line("Would remind subscription {$sub->public_id}: {$days} day(s) remaining");
                    continue;
                }
                try {
                    $link = trim((string) config('saas_renewals.customer_billing_url'));
                    $message = "Your Socirova subscription for {$sub->workspace->name} ends on "
                        . $sub->current_period_ends_at->format('Y-m-d')
                        . ". Renew using a new secure hosted payment. Your card will not be charged automatically."
                        . ($link !== '' ? "\nManage billing: {$link}" : '');
                    Mail::raw($message, function ($mail) use ($owner): void {
                        $mail->to($owner->email)->subject('Socirova subscription renewal reminder');
                    });
                    DB::table('billing_renewal_reminders')->insert([
                        'subscription_id' => $sub->getKey(),
                        'period_ends_at' => $sub->current_period_ends_at,
                        'days_before' => $days,
                        'sent_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $sent++;
                } catch (Throwable $e) {
                    $errors++;
                    report($e);
                    $this->warn('Reminder failed for subscription ID ' . $sub->getKey());
                }
            }
        }
        $this->info("Reminders sent: {$sent}; errors: {$errors}");
        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
