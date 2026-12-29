<?php

namespace App\Filament\Pages;

use App\Models\Center;
use App\Models\User;
use App\Services\Expenses\ExpenseInterestAccess;
use App\Services\Expenses\ExpensePaidDateService;
use App\Services\Expenses\IncomeAdjustmentService;
use App\Services\OrganizationAccessService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class IncomeInterestAdjustment extends Page
{
    use WithFileUploads;

    protected static ?string $slug = 'income-interest-adjustment';

    protected static ?string $title = 'Income & Interest Adjustment';

    protected static ?string $navigationLabel = 'Income & Interest';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected string $view = 'filament.pages.income-interest-adjustment';

    public string $section = 'receipts';

    public ?int $centerId = null;

    public string $incomeAmount = '';

    public string $incomeDate = '';

    public string $incomeSource = '';

    public string $incomeReference = '';

    public string $incomeRemarks = '';

    public $incomeDocument = null;

    public ?int $historyClaimId = null;

    public ?int $incomeId = null;

    public string $effectiveDate = '';

    public string $mode = 'manual';

    public string $autoAmount = '';

    /** @var array<int, string> */
    public array $allocations = [];

    public bool $confirming = false;

    public ?int $paidClaimId = null;

    public string $paidDate = '';

    public string $paidReason = '';

    public string $rate = '2.00';

    public string $rateDate = '';

    public string $rateReason = '';

    public ?int $reversalLineId = null;

    public string $reversalDate = '';

    public string $reversalReason = '';

    public function mount(): void
    {
        $centers = $this->centerOptions();
        if ($centers->count() === 1) {
            $this->centerId = (int) $centers->first()->id;
        }
        $this->incomeDate = now('Asia/Kolkata')->toDateString();
        $this->effectiveDate = $this->incomeDate;
        $this->rateDate = $this->incomeDate;
        $this->reversalDate = $this->incomeDate;
        $section = (string) request()->query('section', $this->section);
        if (in_array($section, ['receipts', 'adjust', 'history', 'dates'], true)) {
            $this->section = $section;
        }
    }

    public function updatedCenterId(): void
    {
        $this->incomeId = null;
        $this->allocations = [];
        $this->confirming = false;
        $this->historyClaimId = null;
    }

    public function updatedIncomeId(): void
    {
        if (! $this->incomeId || ! $this->centerId) {
            return;
        }
        $receipts = app(IncomeAdjustmentService::class)->incomeSummary($this->actor(), $this->centerId)['receipts'] ?? [];
        foreach ($receipts as $receipt) {
            if ((int) ($receipt['id'] ?? 0) === (int) $this->incomeId && filled($receipt['income_date'] ?? null)) {
                $this->effectiveDate = (string) $receipt['income_date'];
            }
        }
    }

    public function saveIncome(): void
    {
        $user = $this->actor();
        try {
            $documents = [];
            if ($this->incomeDocument instanceof TemporaryUploadedFile) {
                $documents[] = $this->incomeDocument;
            }
            app(IncomeAdjustmentService::class)->recordIncome($user, [
                'center_id' => $this->centerId,
                'amount' => $this->incomeAmount,
                'income_date' => $this->incomeDate,
                'source' => $this->incomeSource,
                'reference' => $this->incomeReference,
                'remarks' => $this->incomeRemarks,
            ], $documents);
            $this->incomeAmount = '';
            $this->incomeReference = '';
            $this->incomeRemarks = '';
            $this->incomeDocument = null;
            Notification::make()->title('Income receipt saved.')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not save the income receipt.')->danger()->send();
        }
    }

    public function suggestFifo(): void
    {
        $this->mode = 'auto';
        try {
            $preview = app(IncomeAdjustmentService::class)->preview($this->actor(), [
                'center_id' => $this->centerId,
                'income_id' => $this->incomeId,
                'effective_date' => $this->effectiveDate,
                'mode' => 'auto',
                'total_amount' => $this->autoAmount,
            ]);
            $this->allocations = [];
            foreach ($preview['lines'] as $line) {
                $this->allocations[(int) $line['expense_claim_id']] = $line['amount'];
            }
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not suggest an allocation.')->danger()->send();
        }
    }

    public function reviewAdjustment(): void
    {
        try {
            app(IncomeAdjustmentService::class)->preview($this->actor(), $this->adjustmentPayload());
            $this->confirming = true;
        } catch (ValidationException $exception) {
            $this->confirming = false;
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Check the allocation.')->danger()->send();
        }
    }

    public function confirmAdjustment(): void
    {
        try {
            app(IncomeAdjustmentService::class)->confirm($this->actor(), $this->adjustmentPayload() + [
                'idempotency_key' => 'web-'.uniqid(),
            ]);
            $this->allocations = [];
            $this->confirming = false;
            Notification::make()->title('Income adjustment saved.')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not save the adjustment.')->danger()->send();
        }
    }

    public function saveRate(): void
    {
        try {
            app(IncomeAdjustmentService::class)->changeRate($this->actor(), $this->rate, $this->rateDate, $this->rateReason);
            $this->rateReason = '';
            Notification::make()->title('Interest rate saved.')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not save the interest rate.')->danger()->send();
        }
    }

    public function requestReversal(): void
    {
        try {
            app(IncomeAdjustmentService::class)->requestReversal($this->actor(), (int) $this->reversalLineId, $this->reversalDate, $this->reversalReason);
            Notification::make()->title('Reversal requested.')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not request the reversal.')->danger()->send();
        }
    }

    public function authorizeReversal(int $reversalId): void
    {
        try {
            app(IncomeAdjustmentService::class)->authorizeReversal($this->actor(), $reversalId);
            Notification::make()->title('Reversal authorized.')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not authorize the reversal.')->danger()->send();
        }
    }

    public function executeReversal(int $reversalId): void
    {
        try {
            app(IncomeAdjustmentService::class)->executeReversal($this->actor(), $reversalId);
            Notification::make()->title('Reversal executed.')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not execute the reversal.')->danger()->send();
        }
    }

    public function updatePaidDate(): void
    {
        try {
            $claim = \App\Models\ExpenseClaim::query()->findOrFail($this->paidClaimId);
            app(ExpensePaidDateService::class)->update($this->actor(), $claim, $this->paidDate, $this->paidReason);
            $this->paidReason = '';
            Notification::make()->title('Actual paid date updated.')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not update the paid date.')->danger()->send();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function pageData(): array
    {
        $user = auth()->user();
        if (! $user instanceof User || $this->centerId === null) {
            return [
                'income' => ['total_income_received' => '0.00', 'total_adjusted_income' => '0.00', 'available_unadjusted_income' => '0.00', 'receipts' => []],
                'eligible' => [],
                'history' => [],
                'paid' => [],
                'paid_history' => [],
                'preview' => null,
                'can_record' => false,
                'can_change_rate' => $user instanceof User && app(ExpenseInterestAccess::class)->canChangeRate($user),
                'can_authorize' => $user instanceof User && app(ExpenseInterestAccess::class)->canAuthorizeReversal($user),
            ];
        }
        $service = app(IncomeAdjustmentService::class);
        $preview = null;
        if ($this->incomeId) {
            try {
                $preview = $service->preview($user, $this->adjustmentPayload());
            } catch (ValidationException) {
                $preview = null;
            }
        }

        return [
            'income' => $service->incomeSummary($user, $this->centerId),
            'eligible' => $service->eligibleExpenses($user, $this->centerId),
            'history' => $service->history($user, $this->centerId),
            'paid' => app(ExpensePaidDateService::class)->paidClaims($user, $this->centerId),
            'paid_history' => $this->historyClaimId
                ? app(ExpensePaidDateService::class)->history($user, \App\Models\ExpenseClaim::query()->findOrFail($this->historyClaimId))
                : [],
            'preview' => $preview,
            'can_record' => app(ExpenseInterestAccess::class)->canRecord($user),
            'can_change_rate' => app(ExpenseInterestAccess::class)->canChangeRate($user),
            'can_authorize' => app(ExpenseInterestAccess::class)->canAuthorizeReversal($user),
        ];
    }

    /**
     * @return Collection<int, Center>
     */
    public function centerOptions(): Collection
    {
        $user = auth()->user();
        $ids = $user instanceof User ? app(OrganizationAccessService::class)->visibleCenterIds($user) : [];

        return Center::query()
            ->orderBy('name')
            ->when(is_array($ids), fn ($q) => $q->whereIn('id', $ids === [] ? [-1] : $ids))
            ->get(['id', 'name']);
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(ExpenseInterestAccess::class)->canView($user);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->isAdmin() === true && static::canAccess();
    }

    public static function getNavigationLabel(): string
    {
        return 'Income & Interest Adjustment';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Finance & Expenses';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function adjustmentPayload(): array
    {
        $lines = [];
        foreach ($this->allocations as $claimId => $amount) {
            if (trim((string) $amount) === '' || (string) $amount === '0' || (string) $amount === '0.00') {
                continue;
            }
            $lines[] = ['expense_claim_id' => (int) $claimId, 'amount' => (string) $amount];
        }

        return [
            'center_id' => $this->centerId,
            'income_id' => $this->incomeId,
            'effective_date' => $this->effectiveDate,
            'mode' => $this->mode,
            'lines' => $lines,
        ];
    }
}
