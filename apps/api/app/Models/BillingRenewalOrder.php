<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class BillingRenewalOrder extends Model
{
    protected $table = 'billing_renewal_orders';
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'checkout_expires_at' => 'datetime',
            'expected_period_ends_at' => 'datetime',
            'period_starts_at' => 'datetime',
            'period_ends_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(BillingSslcommerzPayment::class, 'payment_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(WorkspaceSubscription::class, 'subscription_id');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
