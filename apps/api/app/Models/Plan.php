<?php

namespace App\Models;

use App\Enums\PlanStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Plan extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'trial_days',
        'status',
        'is_public',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'trial_days' => 'integer',
            'status' => PlanStatus::class,
            'is_public' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $plan): void {
            $plan->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PlanPrice::class);
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(PlanEntitlement::class);
    }

    public function scopePubliclyAvailable(
        Builder $query
    ): Builder {
        return $query
            ->where('status', PlanStatus::Active->value)
            ->where('is_public', true);
    }
}
