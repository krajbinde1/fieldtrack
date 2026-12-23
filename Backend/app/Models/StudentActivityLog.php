<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentActivityLog extends Model
{
    protected $fillable = ['admission_id', 'inspection_batch_id', 'actor_user_id', 'action', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }
}
