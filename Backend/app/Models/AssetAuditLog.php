<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssetAuditLog extends Model
{
    protected $fillable = ['asset_id', 'center_id', 'actor_user_id', 'action', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }
}
