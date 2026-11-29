<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformStaffInvitation extends Model
{
    protected $fillable = ['user_id', 'invited_by', 'token_hash', 'expires_at', 'accepted_at'];
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime'];
    }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
