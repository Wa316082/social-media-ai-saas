<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Business profile (Module 11 slice 1): one row per workspace with
 * the brand facts AI generation writes in — name, what the business
 * does, tone, target audience. All fields nullable: an empty profile
 * means "no context", never a blocker. No sensitive data.
 */
class BusinessProfile extends Model
{
    protected $fillable = [
        'workspace_id',
        'business_name',
        'description',
        'tone',
        'target_audience',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
