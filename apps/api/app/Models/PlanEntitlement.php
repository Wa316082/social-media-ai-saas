<?php

namespace App\Models;

use App\Enums\PlanFeature;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanEntitlement extends Model
{
    protected $fillable = [
        'feature_key',
        'is_enabled',
        'limit_value',
    ];

    protected function casts(): array
    {
        return [
            'feature_key' => PlanFeature::class,
            'is_enabled' => 'boolean',
            'limit_value' => 'integer',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
