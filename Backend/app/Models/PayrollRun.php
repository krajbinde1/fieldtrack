<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    public const DRAFT = 'draft';

    public const PENDING_COORDINATOR = 'pending_coordinator';

    public const PENDING_DIRECTOR = 'pending_director';

    public const APPROVED = 'approved_pending_payment';

    public const PARTIALLY_PAID = 'partially_paid';

    public const PAID = 'paid';

    public const REJECTED = 'rejected';

    public const RETURNED = 'returned';

    protected $fillable = [
        'center_id', 'year', 'month', 'status', 'structure_method', 'calendar_days',
        'settings_snapshot', 'totals', 'submitted_by', 'submitted_at', 'early_exception_reason', 'reopen_reason',
    ];

    protected function casts(): array
    {
        return [
            'settings_snapshot' => 'array',
            'totals' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollEmployeeLine::class);
    }

    public function locked(): bool
    {
        return in_array($this->status, [self::APPROVED, self::PARTIALLY_PAID, self::PAID], true);
    }
}
