<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Campaign (Module 11 Phase 1): a subject + a fixed number of posts
 * to generate (total_posts, 1–50, required — no unlimited in Phase 1)
 * for a set of social accounts, approved by hand before publishing.
 *
 * Lifecycle: draft → generating (job running) → awaiting_approval
 * (drafts exist, waiting on approve/reject) → ready (no pending
 * drafts left). Automatic scheduling / auto-publish is Phase 2.
 */
class Campaign extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_GENERATING = 'generating';
    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';
    public const STATUS_READY = 'ready';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_GENERATING,
        self::STATUS_AWAITING_APPROVAL,
        self::STATUS_READY,
    ];

    protected $fillable = [
        'workspace_id',
        'created_by',
        'subject',
        'total_posts',
        'social_account_ids',
        'status',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'social_account_ids' => 'array',
            'total_posts' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /** Drafts still waiting on a decision (unapproved, status draft). */
    public function pendingPosts(): HasMany
    {
        return $this->posts()
            ->where('status', Post::STATUS_DRAFT)
            ->whereNull('approved_at');
    }
}
