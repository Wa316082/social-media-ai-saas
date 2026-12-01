<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BillingSslcommerzPayment extends Model
{
    protected $table = 'billing_sslcommerz_payments';
    protected $fillable = [
        'tran_id', 'workspace_id', 'plan_price_id', 'initiated_by',
        'status', 'is_test', 'amount_minor', 'currency', 'provider_session_key',
        'gateway_url', 'validation_id', 'bank_transaction_id',
        'risk_level', 'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'risk_level' => 'integer',
            'is_test' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function fulfillment(): HasOne
    {
        return $this->hasOne(BillingSslcommerzFulfillment::class, 'payment_id');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function price(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class, 'plan_price_id');
    }
}
