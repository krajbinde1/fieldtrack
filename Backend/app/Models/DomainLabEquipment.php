<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DomainLabEquipment extends Model
{
    protected $table = 'domain_lab_equipment';

    protected $fillable = [
        'job_role',
        'qp_code',
        'equipment_name',
        'specification',
        'required_quantity',
        'unit',
        'training_capacity',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'required_quantity' => 'integer',
            'training_capacity' => 'integer',
        ];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'domain_lab_equipment_id');
    }
}
