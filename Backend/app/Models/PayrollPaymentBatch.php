<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollPaymentBatch extends Model
{
    protected $fillable = [
        'payroll_run_id', 'center_id', 'payment_date', 'payment_mode', 'batch_reference',
        'proof_path', 'recorded_by', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
        ];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PayrollPayment::class, 'batch_id');
    }
}
