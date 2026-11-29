<?php
namespace App\Models;

use App\Enums\PlatformRole;
use App\Enums\PlatformStaffStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformStaff extends Model
{
    protected $table = 'platform_staff';

    protected $fillable = ['role', 'status', 'granted_by', 'permissions'];

    protected function casts(): array
    {
        return [
            'role' => PlatformRole::class,
            'status' => PlatformStaffStatus::class,
            'permissions' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
