<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingSslcommerzFulfillment extends Model
{
    protected $table = 'billing_sslcommerz_fulfillments';

    // This record must be created only by the internal activation service.
    protected $guarded = ['*'];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(BillingSslcommerzPayment::class, 'payment_id');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(WorkspaceSubscription::class, 'workspace_subscription_id');
    }
}
