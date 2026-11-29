<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformStaffAuditLog extends Model
{
    protected $fillable = ['staff_id', 'actor_id', 'action', 'before', 'after'];
    protected function casts(): array { return ['before' => 'array', 'after' => 'array']; }
}
