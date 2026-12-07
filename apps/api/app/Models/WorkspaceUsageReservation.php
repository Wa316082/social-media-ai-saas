<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class WorkspaceUsageReservation extends Model
{
    protected $fillable = [
        'workspace_id', 'feature_key', 'period', 'units', 'status', 'ai_generation_id',
    ];
}
