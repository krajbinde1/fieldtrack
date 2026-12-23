<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeBankDetail extends Model
{
    protected $fillable = [
        'employee_id', 'account_holder_name', 'bank_name', 'account_number',
        'ifsc_code', 'branch_name', 'account_type', 'proof_path', 'is_current', 'created_by',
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

    public function isComplete(): bool
    {
        $account = preg_replace('/\s+/', '', (string) $this->account_number) ?? '';
        $ifsc = strtoupper(trim((string) $this->ifsc_code));

        return trim((string) $this->account_holder_name) !== ''
            && trim((string) $this->bank_name) !== ''
            && trim((string) $this->branch_name) !== ''
            && preg_match('/^[A-Za-z0-9]{6,18}$/', $account) === 1
            && preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc) === 1;
    }
}
