<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssetNumberingSetting extends Model
{
    protected $fillable = ['prefix', 'next_sequence'];
}
