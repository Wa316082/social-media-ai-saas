<?php

namespace App\Models;

use App\Enums\BillingInterval;
use App\Enums\WorkspaceSubscriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class WorkspaceSubscription extends Model
{
    protected $fillable = [
        'workspace_id', 'plan_id', 'plan_price_id', 'status', 'source', 'provider',
        'provider_customer_id', 'provider_subscription_id', 'currency',
        'amount_minor', 'billing_interval', 'started_at', 'trial_ends_at',
        'current_period_starts_at', 'current_period_ends_at',
        'cancel_at_period_end', 'canceled_at', 'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => WorkspaceSubscriptionStatus::class,
            'billing_interval' => BillingInterval::class,
            'amount_minor' => 'integer',
            'cancel_at_period_end' => 'boolean',
            'started_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'current_period_starts_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'canceled_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $subscription): void {
            $subscription->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function planPrice(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class);
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(WorkspaceSubscriptionEntitlement::class);
    }
}
