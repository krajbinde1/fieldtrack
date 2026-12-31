<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CenterFundCredit extends Model
{
    protected $fillable = [
        'center_id',
        'fund_raise_request_id',
        'direct_fund_authorization_id',
        'reference',
        'fund_reference',
        'amount',
        'remaining_principal',
        'credited_on',
        'payment_mode',
        'utr',
        'remarks',
        'document_disk',
        'document_path',
        'document_name',
        'idempotency_key',
        'credited_by',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'remaining_principal' => 'decimal:2',
            'credited_on' => 'date',
            'reversed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (CenterFundCredit $credit): void {
            if (! $credit->isDirty('fund_reference')) {
                return;
            }
            $original = (string) $credit->getOriginal('fund_reference');
            if ($original !== '') {
                $credit->fund_reference = $original;
            }
        });
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(FundRaiseRequest::class, 'fund_raise_request_id');
    }

    public function authorization(): BelongsTo
    {
        return $this->belongsTo(CenterDirectFundAuthorization::class, 'direct_fund_authorization_id');
    }

    public function acknowledgements(): HasMany
    {
        return $this->hasMany(CenterFundCreditAcknowledgement::class);
    }

    public function creditedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'credited_by');
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }
}
