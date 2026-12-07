<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Campaign (Module 11 Phase 1 + Phase 2): a subject + posts for a set
 * of social accounts.
 *
 * Phase 1 (manual): total_posts required 1–50; lifecycle draft →
 * generating (job running) → awaiting_approval (drafts exist, waiting
 * on approve/reject) → ready (no pending drafts left).
 *
 * Phase 2 (auto): total_posts is NULLABLE — a number means the
 * campaign auto-completes after that many PUBLISHED posts, null means
 * unlimited until Stop (Model 1). interval_hours (1–24, default 2)
 * is the user-picked gap between auto posts. Lifecycle: draft →
 * active (auto loop running, next_run_at set) → completed (limit
 * reached) or stopped (Stop button, or the loop stopped itself on
 * credit / post-limit exhaustion with last_error set). The first auto
 * post goes out after the first interval — never immediately on start.
 * Auto posts publish WITHOUT manual approval and are marked
 * approved_at by the job itself.
 */
class Campaign extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_GENERATING = 'generating';
    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';
    public const STATUS_READY = 'ready';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_STOPPED = 'stopped';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_GENERATING,
        self::STATUS_AWAITING_APPROVAL,
        self::STATUS_READY,
        self::STATUS_ACTIVE,
        self::STATUS_COMPLETED,
        self::STATUS_STOPPED,
    ];

    protected $fillable = [
        'workspace_id',
        'created_by',
        'subject',
        'total_posts',
        'interval_hours',
        'next_run_at',
        'social_account_ids',
        'status',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'social_account_ids' => 'array',
            'total_posts' => 'integer',
            'interval_hours' => 'integer',
            'next_run_at' => 'datetime',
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

    /** Posts the auto loop (or a manual publish) actually got live. */
    public function publishedPosts(): HasMany
    {
        return $this->posts()->where('status', Post::STATUS_PUBLISHED);
    }
}
