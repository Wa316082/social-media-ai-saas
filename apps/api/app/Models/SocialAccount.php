<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialAccount extends Model
{
    public const PROVIDERS = [
        'facebook',
        'instagram',
        'linkedin',
        'x',
        'pinterest',
        'tiktok',
        'youtube',
    ];

    public const TEST_PROVIDER = 'test';

    public const STATUSES = ['connected', 'expired', 'error', 'disconnected'];

    /**
     * Statuses that occupy an entitlement slot. Disconnected rows are kept
     * for audit but free the slot and are hidden from the accounts list.
     */
    public const SLOT_STATUSES = ['connected', 'expired', 'error'];

    protected $fillable = [
        'workspace_id',
        'provider',
        'provider_account_id',
        'name',
        'username',
        'avatar_url',
        'scopes',
        'status',
        'access_token',
        'refresh_token',
        'token_type',
        'expires_at',
        'metadata',
        'last_refreshed_at',
        'last_error',
        'is_test',
        'connected_by',
    ];

    protected function casts(): array
    {
        return [
            // Encrypted at rest. The ciphertext is what lands in the DB;
            // the plain token only ever exists in memory.
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'scopes' => 'array',
            'metadata' => 'array',
            'expires_at' => 'datetime',
            'last_refreshed_at' => 'datetime',
            'is_test' => 'boolean',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }

    public function occupiesSlot(): bool
    {
        return in_array($this->status, self::SLOT_STATUSES, true);
    }
}
