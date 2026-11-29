<?php

namespace App\Models;

use App\Enums\PlanFeature;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceSubscriptionEntitlement extends Model
{
    protected $fillable = ['feature_key', 'is_enabled', 'limit_value'];

    protected function casts(): array
    {
        return [
            'feature_key' => PlanFeature::class,
            'is_enabled' => 'boolean',
            'limit_value' => 'integer',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(WorkspaceSubscription::class, 'workspace_subscription_id');
    }
}
