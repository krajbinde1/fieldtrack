<?php

namespace App\Models;

use App\Enums\ExpenseClassification;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExpenseClaim extends Model
{
    protected $fillable = [
        'employee_id',
        'center_id',
        'scheme_id',
        'created_by_user_id',
        'claim_number',
        'payment_reference',
        'status',
        'payment_status',
        'payment_type',
        'expense_classification',
        'vendor_id',
        'wallet_transaction_id',
        'wallet_settlement_status',
        'wallet_settled_at',
        'wallet_confirmed_by',
        'wallet_confirmed_at',
        'current_level',
        'blocked_level',
        'designated_approver_id',
        'required_director_user_ids',
        'total_amount',
        'content_revision',
        'submitted_at',
        'final_approved_at',
        'actual_paid_date',
        'paid_date_verified_at',
        'paid_date_verified_by',
        'rejected_at',
        'rejection_remarks',
    ];

    protected static function booted(): void
    {
        static::updating(function (ExpenseClaim $claim): void {
            if ($claim->isDirty('payment_reference') && filled($claim->getOriginal('payment_reference'))) {
                $claim->payment_reference = $claim->getOriginal('payment_reference');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => ExpenseClaimStatus::class,
            'payment_status' => ExpensePaymentStatus::class,
            'payment_type' => ExpensePaymentType::class,
            'expense_classification' => ExpenseClassification::class,
            'wallet_settled_at' => 'datetime',
            'wallet_confirmed_at' => 'datetime',
            'current_level' => 'integer',
            'blocked_level' => 'integer',
            'required_director_user_ids' => 'array',
            'total_amount' => 'decimal:2',
            'content_revision' => 'integer',
            'submitted_at' => 'datetime',
            'final_approved_at' => 'datetime',
            'actual_paid_date' => 'date',
            'paid_date_verified_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(Scheme::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function designatedApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'designated_approver_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function edits(): HasMany
    {
        return $this->hasMany(ExpenseClaimEdit::class)->orderBy('id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ExpenseApproval::class)->orderBy('level');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(ExpensePayment::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(ExpenseReminder::class)->orderByDesc('sent_at')->orderByDesc('id');
    }

    public function claimNumber(): string
    {
        return $this->claim_number;
    }

    public function usesCenterWallet(): bool
    {
        return $this->payment_type?->usesCenterWallet() === true;
    }

    public function usesVendorPayment(): bool
    {
        return $this->payment_type === ExpensePaymentType::VendorPayment;
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function walletTransaction(): BelongsTo
    {
        return $this->belongsTo(CenterWalletTransaction::class, 'wallet_transaction_id');
    }

    public function displayStatus(): string
    {
        if ($this->status === ExpenseClaimStatus::Rejected) {
            $this->loadMissing('approvals');
            $financeRejected = $this->approvals->contains(
                fn ($approval): bool => (int) $approval->level === 5 && $approval->action === 'rejected',
            );

            return $financeRejected ? 'Rejected by Finance' : 'Rejected';
        }

        if ($this->isFullyPaid()) {
            return $this->wasSettledFromWallet() ? 'Settled with Center Wallet' : 'Paid';
        }

        if ($this->isPartiallyPaid()) {
            return 'Partially Paid';
        }

        if ($this->status === ExpenseClaimStatus::Approved && $this->payment_status === ExpensePaymentStatus::Unpaid) {
            return 'Approved – Pending Payment';
        }

        $level = $this->pendingApprovalLevel();
        if ($this->status === ExpenseClaimStatus::PendingDirector) {
            $directors = app(\App\Services\Expenses\ExpenseDirectorApprovals::class);
            if ($directors->approvedCount($this) > 0 && ! $directors->allApproved($this)) {
                return 'Partially Approved – Pending Director';
            }
        }

        if ($level !== null && $this->status !== ExpenseClaimStatus::NeedsResolution) {
            return match ($level) {
                1 => 'Pending at Center Manager',
                2 => 'Pending at Center Coordinator',
                3 => 'Pending at Director',
                4 => 'Pending at Admin',
                default => $this->status->label(),
            };
        }

        return $this->status->label();
    }

    /**
     * Finance list status uses the completed payment record, not the requested payment type.
     */
    public function financeListStatus(): string
    {
        if ($this->status === ExpenseClaimStatus::Rejected) {
            return $this->displayStatus();
        }

        if ($this->isFullyPaid()) {
            return $this->wasSettledFromWallet()
                ? 'Settled with Center Wallet'
                : 'Direct Paid to Vendor';
        }

        if ($this->isPartiallyPaid()) {
            return 'Partially Paid';
        }

        if ($this->status === ExpenseClaimStatus::Approved
            && ! $this->isFullyPaid()) {
            return 'Pending Payment';
        }

        return $this->displayStatus();
    }

    public function financeListStatusColor(): string
    {
        $status = $this->financeListStatus();

        return match (true) {
            $status === 'Pending Payment' => 'warning',
            in_array($status, ['Direct Paid to Vendor', 'Settled with Center Wallet', 'Paid'], true) => 'success',
            $status === 'Partially Paid' => 'warning',
            str_contains($status, 'Rejected') => 'danger',
            default => 'gray',
        };
    }

    public function paymentStatusLabel(): string
    {
        if ($this->status === ExpenseClaimStatus::Rejected) {
            return 'Rejected';
        }

        if ($this->isFullyPaid()) {
            return 'Paid';
        }

        if ($this->isPartiallyPaid()) {
            return 'Partially Paid';
        }

        return $this->payment_status?->label() ?? '—';
    }

    public function isFullyPaid(): bool
    {
        if ($this->status === ExpenseClaimStatus::Rejected) {
            return false;
        }

        if (in_array($this->payment_status, [ExpensePaymentStatus::Paid, ExpensePaymentStatus::SettledViaWallet], true)) {
            return true;
        }

        if (strtolower(trim((string) $this->wallet_settlement_status)) === 'settled') {
            return true;
        }

        if ($this->wallet_transaction_id !== null) {
            return true;
        }

        $this->loadMissing(['payment', 'walletTransaction']);
        if ($this->walletTransaction !== null) {
            return true;
        }

        $paid = (float) ($this->payment?->amount ?? 0);

        return $this->payment !== null && ($paid + 0.009) >= (float) $this->total_amount;
    }

    public function isPartiallyPaid(): bool
    {
        if ($this->isFullyPaid()) {
            return false;
        }

        $this->loadMissing('payment');
        $paid = (float) ($this->payment?->amount ?? 0);

        return $paid > 0 && ($paid + 0.009) < (float) $this->total_amount;
    }

    public function wasSettledFromWallet(): bool
    {
        if ($this->payment_status === ExpensePaymentStatus::SettledViaWallet) {
            return true;
        }

        if (strtolower(trim((string) $this->wallet_settlement_status)) === 'settled' || $this->wallet_transaction_id !== null) {
            return true;
        }

        return $this->verifiedPaymentMethod() === ExpensePaymentType::Wallet->value;
    }

    public function paymentBadgeLabel(): string
    {
        if ($this->status === ExpenseClaimStatus::Rejected) {
            return $this->displayStatus();
        }

        if ($this->isFullyPaid()) {
            return 'Paid';
        }

        if ($this->isPartiallyPaid()) {
            return 'Partially Paid';
        }

        if (in_array($this->status, [ExpenseClaimStatus::Approved, ExpenseClaimStatus::PendingFinal], true)) {
            return 'Pending Payment';
        }

        return 'Pending';
    }

    public function walletDisplayName(): string
    {
        $center = trim((string) ($this->center?->name ?? ''));

        return $center !== '' ? $center.' – Center Wallet' : 'Center Wallet';
    }

    public function cardPayeeName(): string
    {
        if ($this->wasSettledFromWallet() || $this->usesCenterWallet()) {
            return $this->walletDisplayName();
        }

        $vendor = trim((string) ($this->vendor?->name ?? ''));

        return $vendor !== '' ? $vendor : 'Vendor not specified';
    }

    public function tableVendorName(): string
    {
        return $this->cardPayeeName();
    }

    public function verifiedPaymentMethod(): ?string
    {
        $this->loadMissing(['payment', 'walletTransaction']);
        $hasPayment = $this->payment !== null;
        $hasDebit = $this->wallet_transaction_id !== null || $this->walletTransaction !== null
            || CenterWalletTransaction::query()->where('expense_id', $this->id)->exists();

        if ($hasPayment && ! $hasDebit) {
            return ExpensePaymentType::VendorPayment->value;
        }
        if ($hasDebit && ! $hasPayment) {
            return ExpensePaymentType::Wallet->value;
        }

        return null;
    }

    public function verifiedPaymentMethodLabel(): ?string
    {
        return match ($this->verifiedPaymentMethod()) {
            ExpensePaymentType::VendorPayment->value => 'Vendor Payment',
            ExpensePaymentType::Wallet->value => 'Wallet Payment',
            default => null,
        };
    }

    public function displayPaymentTypeLabel(): string
    {
        if ($this->isFullyPaid()) {
            return $this->verifiedPaymentMethodLabel() ?? ($this->wasSettledFromWallet() ? 'Wallet Payment' : 'Vendor Payment');
        }

        return $this->payment_type?->label() ?? 'Reimbursement';
    }

    public function tablePayId(): string
    {
        return \App\Support\ExpensePaymentReference::forLedger($this->payment, $this);
    }


    public function tablePaymentTypeLabel(): string
    {
        $method = null;
        if ($this->isFullyPaid()) {
            $method = $this->verifiedPaymentMethod()
                ?? ($this->wasSettledFromWallet() ? ExpensePaymentType::Wallet->value : ExpensePaymentType::VendorPayment->value);
        }

        $type = $method !== null
            ? ExpensePaymentType::tryFrom($method)
            : $this->payment_type;

        return match ($type) {
            ExpensePaymentType::VendorPayment => 'Vendor Payment',
            ExpensePaymentType::Wallet => 'Center Wallet / Petty Cash',
            default => $type?->label() ?? '—',
        };
    }

    public function tableExpenseTypeLabel(): string
    {
        $classification = $this->expense_classification;
        if (! $classification instanceof ExpenseClassification) {
            $this->loadMissing('items');
            $classification = $this->items
                ->map(fn ($item) => $item->expense_classification)
                ->filter()
                ->unique()
                ->first();
        }

        return match ($classification) {
            ExpenseClassification::Asset => 'Asset Expense',
            ExpenseClassification::Operating => 'Operating Expense',
            default => '—',
        };
    }

    public function tableDescription(): string
    {
        $this->loadMissing('items');
        $text = $this->items
            ->map(fn ($item): string => trim((string) $item->description))
            ->filter()
            ->unique()
            ->implode(' ');

        return $text !== '' ? $text : '—';
    }

    /**
     * The stage that can still be acted on. A stored approval closes that stage
     * even when the status column has not caught up.
     */
    public function pendingApprovalLevel(): ?int
    {
        if ($this->status === ExpenseClaimStatus::NeedsResolution) {
            return $this->blocked_level !== null
                ? (int) $this->blocked_level
                : ((int) $this->current_level > 0 ? (int) $this->current_level : null);
        }

        if ($this->status === ExpenseClaimStatus::Approved
            && $this->payment_status === ExpensePaymentStatus::Unpaid) {
            $directors = app(\App\Services\Expenses\ExpenseDirectorApprovals::class);
            if ($directors->stageOpen($this)) {
                return 3;
            }

            return null;
        }

        if (! $this->status instanceof ExpenseClaimStatus || ! $this->status->isPendingApproval()) {
            return null;
        }

        $this->loadMissing(['approvals', 'createdBy']);
        $start = $this->createdBy?->isCenterManager() === true ? 2 : 1;
        $approved = [];
        foreach ($this->approvals as $approval) {
            if ($approval->action === 'approved') {
                $approved[(int) $approval->level] = true;
            }
        }

        $directors = app(\App\Services\Expenses\ExpenseDirectorApprovals::class);

        for ($level = $start; $level <= 4; $level++) {
            if ($level === 3) {
                if ($directors->stageOpen($this)) {
                    return 3;
                }

                continue;
            }

            if (! isset($approved[$level])) {
                return $level;
            }
        }

        return null;
    }
}
