<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Post extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_PUBLISHING = 'publishing';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_FAILED = 'failed';
    public const STATUS_PARTIAL = 'partial';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SCHEDULED,
        self::STATUS_QUEUED,
        self::STATUS_PUBLISHING,
        self::STATUS_PUBLISHED,
        self::STATUS_FAILED,
        self::STATUS_PARTIAL,
    ];

    /** Statuses a post may be deleted from (history is kept otherwise). */
    public const DELETABLE_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SCHEDULED,
        self::STATUS_FAILED,
    ];

    protected $fillable = [
        'workspace_id',
        'author_id',
        'text',
        'status',
        'scheduled_at',
        'published_at',
        'media',
        'ai_generation_id',
        'campaign_id',
        'approved_at',
        'error',
        'publish_note',
    ];

    protected function casts(): array
    {
        return [
            'media' => 'array',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(PostTarget::class);
    }

    public function socialAccounts(): BelongsToMany
    {
        return $this->belongsToMany(SocialAccount::class, 'post_targets')
            ->withPivot(['status', 'provider_post_id', 'provider_post_url', 'error', 'published_at'])
            ->withTimestamps();
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(AiGeneration::class, 'ai_generation_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** Image entries from the media JSON (kind === 'image'). */
    public function images(): array
    {
        return array_values(array_filter(
            (array) ($this->media ?? []),
            fn ($item): bool => is_array($item) && ($item['kind'] ?? null) === 'image'
        ));
    }

    /** Video entry from the media JSON (kind === 'video'), or null. */
    public function video(): ?array
    {
        foreach ((array) ($this->media ?? []) as $item) {
            if (is_array($item) && ($item['kind'] ?? null) === 'video') {
                return $item;
            }
        }

        return null;
    }
}
