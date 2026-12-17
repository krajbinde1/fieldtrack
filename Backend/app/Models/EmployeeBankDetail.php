<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeBankDetail extends Model
{
    protected $fillable = [
        'employee_id', 'account_holder_name', 'bank_name', 'account_number',
        'ifsc_code', 'branch_name', 'is_current', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_current' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function maskedAccount(): string
    {
        $digits = preg_replace('/\D/', '', (string) $this->account_number) ?? '';
        $last = substr($digits, -4);

        return 'XXXXXX'.($last !== '' ? $last : '0000');
    }
}
