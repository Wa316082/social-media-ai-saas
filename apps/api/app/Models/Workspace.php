<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Workspace extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'owner_id',
        'timezone',
        'status',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $workspace): void {
            $workspace->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMember::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'workspace_members'
        )->withPivot(['role', 'status', 'joined_at',])->withTimestamps();
    }

    /** Connected provider accounts (Module 9, docs Phase 7.1). */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** Brand voice for AI generation (Module 11 slice 1) — at most one row. */
    public function businessProfile(): HasOne
    {
        return $this->hasOne(BusinessProfile::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder {
        return $query
            ->where('status', 'active')
            ->whereHas('memberships', function (Builder $q) use ($user) {
                $q->where('user_id', $user->getKey())
                    ->where('status', 'active');
            });
    }
}
