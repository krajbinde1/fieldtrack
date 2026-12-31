<?php

namespace App\Filament\Pages;

use App\Models\BudgetWithdrawalRequest;
use App\Models\FundRaiseRequest;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\Budget\CenterBudgetAccess;
use App\Services\Budget\CenterBudgetReportService;
use App\Services\Budget\CenterBudgetService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class CenterBudgetManagement extends Page
{
    use WithFileUploads;

    protected static ?string $slug = 'center-budget';

    protected static ?string $title = 'Center Budget & Fund Management';

    protected static ?string $navigationLabel = 'Center Budget & Fund Management';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.center-budget-management';

    public string $section = 'dashboard';

    public mixed $centerId = null;

    public string $amount = '';

    public string $reason = '';

    public string $recommendedAmount = '';

    public string $approvedAmount = '';

    public string $creditDate = '';

    public string $utr = '';

    public string $remarks = '';

    public string $incomeSource = '';

    public string $incomeDate = '';

    public string $paymentMode = 'bank_transfer';

    public string $creditSource = 'request';

    public mixed $requestId = null;

    public mixed $authorizationId = null;

    public mixed $withdrawalId = null;

    public string $creditIdempotencyKey = '';

    public string $incomeIdempotencyKey = '';

    public string $withdrawalIdempotencyKey = '';

    public string $from = '';

    public string $to = '';

    public string $ledgerType = '';

    public string $ledgerReference = '';

    public bool $showCreditForm = false;

    public bool $showFundRaiseForm = false;

    public string $requestIdempotencyKey = '';

    public bool $showIncomeForm = false;

    public bool $showWithdrawalForm = false;

    public bool $showAuthorizationForm = false;

    public $supportingDocument = null;

    public function mount(): void
    {
        $user = auth()->user();
        $centers = $user instanceof User ? app(CenterBudgetAccess::class)->centerIds($user) : [];
        $selected = $user instanceof User ? app(AdminCenterContext::class)->centerFor($user) : null;
        if ($selected) {
            $this->centerId = (int) $selected->id;
        } elseif (count($centers) === 1) {
            $this->centerId = $centers[0];
        }
        $today = now('Asia/Kolkata')->toDateString();
        $this->creditDate = $today;
        $this->incomeDate = $today;
        $this->to = $today;
        $section = (string) request()->query('section', $this->section);
        if (in_array($section, ['dashboard', 'requests', 'credits', 'income', 'withdrawals', 'ledger', 'interest', 'reports'], true)) {
            $this->section = $section;
        }
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(CenterBudgetAccess::class)->canView($user);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Finance & Expenses';
    }

    /**
     * @return array<string, mixed>
     */
    public function board(): array
    {
        $user = $this->actor();
        $service = app(CenterBudgetService::class);
        $selectedCenterId = $this->intOrNull($this->centerId);
        $dashboard = $service->dashboard($user, $selectedCenterId);
        $centerId = $selectedCenterId ?? ($dashboard['selected_center_id'] ?? null);
        $requests = $service->requests($user, $centerId);

        return [
            'dashboard' => $dashboard,
            'requests' => $requests,
            'pending_credits' => array_values(array_filter($requests, fn (array $row): bool => in_array($row['status'], ['approved_pending_budget_credit', 'partially_credited'], true))),
            'credits' => $service->credits($user, $centerId),
            'authorizations' => $service->directAuthorizations($user, $centerId),
            'incomes' => $service->incomes($user, $centerId),
            'withdrawals' => $service->withdrawalRequests($user, $centerId),
            'ledger' => $centerId ? $service->ledger($user, (int) $centerId, $this->from ?: null, $this->to ?: null, $this->ledgerType ?: null, $this->ledgerReference ?: null) : ['entries' => [], 'reservations' => [], 'summary' => []],
            'interest' => $centerId ? $service->interestStatement($user, (int) $centerId, $this->to ?: null, $this->from ?: null) : ['summary' => [], 'statement' => [], 'principal_ledger' => [], 'lots' => []],
            'report' => app(CenterBudgetReportService::class)->report($user, array_filter([
                'center_id' => $centerId,
                'from' => $this->from ?: null,
                'to' => $this->to ?: null,
            ])),
            'reconciliation' => ($user->isAdmin() || $user->isDirector() || $user->isFinanceTeam())
                ? $service->reconciliation($user, $centerId)
                : ['centers' => []],
            'uses_admin_tabs' => $user->isAdmin(),
            'all_centers_label' => ($user->isAdmin() || $user->isDirector()) ? 'All Centers' : 'All assigned centers',
        ];
    }

    public function openFundRaiseForm(): void
    {
        $this->showFundRaiseForm = ! $this->showFundRaiseForm;
        if ($this->showFundRaiseForm && $this->requestIdempotencyKey === '') {
            $this->requestIdempotencyKey = (string) str()->uuid();
        }
    }

    public function requestFund(): void
    {
        if ($this->requestIdempotencyKey === '') {
            $this->requestIdempotencyKey = (string) str()->uuid();
        }
        $saved = $this->run(fn () => app(CenterBudgetService::class)->requestFunds($this->actor(), [
            'center_id' => $this->intOrNull($this->centerId),
            'amount' => $this->amount,
            'reason' => $this->reason !== '' ? $this->reason : $this->remarks,
            'remarks' => $this->remarks !== '' ? $this->remarks : $this->reason,
            'idempotency_key' => $this->requestIdempotencyKey,
        ]), $this->actor()->isCenterManager() ? 'Fund requirement submitted.' : 'Fund raise request submitted.');
        if ($saved) {
            $this->showFundRaiseForm = false;
            $this->requestIdempotencyKey = '';
        }
    }

    public function coordinatorSubmit(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->coordinatorReview($this->actor(), $this->fundRequest(), [
            'action' => 'submit',
            'recommended_amount' => $this->recommendedAmount !== '' ? $this->recommendedAmount : $this->amount,
            'remarks' => $this->remarks,
        ]), 'Fund request submitted to Director.');
    }

    public function coordinatorReturn(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->coordinatorReview($this->actor(), $this->fundRequest(), [
            'action' => 'return',
            'remarks' => $this->remarks,
        ]), 'Fund request returned.');
    }

    public function coordinatorReject(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->coordinatorReview($this->actor(), $this->fundRequest(), [
            'action' => 'reject',
            'remarks' => $this->remarks,
        ]), 'Fund request rejected.');
    }

    public function directorApprove(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->directorDecide($this->actor(), $this->fundRequest(), [
            'action' => 'approve',
            'approved_amount' => $this->approvedAmount !== '' ? $this->approvedAmount : $this->amount,
            'remarks' => $this->remarks,
        ]), 'Fund request approved.');
    }

    public function directorReject(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->directorDecide($this->actor(), $this->fundRequest(), [
            'action' => 'reject',
            'remarks' => $this->remarks,
        ]), 'Fund request rejected.');
    }

    public function authorizeDirectFund(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->authorizeDirectFund($this->actor(), [
            'center_id' => $this->intOrNull($this->centerId),
            'amount' => $this->amount,
            'reason' => $this->reason,
            'remarks' => $this->remarks,
        ]), 'Direct Fund Credit authorized.');
        $this->showAuthorizationForm = false;
    }

    public function openCreditForm(): void
    {
        $this->showCreditForm = ! $this->showCreditForm;
        $this->resetPaymentFields();
        if ($this->showCreditForm && $this->creditIdempotencyKey === '') {
            $this->creditIdempotencyKey = (string) str()->uuid();
        }
        if ($this->showCreditForm) {
            $this->syncCreditSelections();
        }
    }

    public function openIncomeForm(): void
    {
        $this->showIncomeForm = ! $this->showIncomeForm;
        $this->resetPaymentFields();
        if ($this->showIncomeForm && $this->incomeIdempotencyKey === '') {
            $this->incomeIdempotencyKey = (string) str()->uuid();
        }
    }

    public function updatedPaymentMode(): void
    {
        $this->utr = '';
    }

    public function updatedCenterId(mixed $value): void
    {
        $this->centerId = $this->intOrNull($value);
        $this->syncCreditSelections();
    }

    public function updatedCreditSource(): void
    {
        $this->syncCreditSelections();
    }

    public function updatedRequestId(mixed $value): void
    {
        $this->requestId = $this->intOrNull($value);
    }

    public function updatedAuthorizationId(mixed $value): void
    {
        $this->authorizationId = $this->intOrNull($value);
    }

    public function updatedWithdrawalId(mixed $value): void
    {
        $this->withdrawalId = $this->intOrNull($value);
    }

    public function referenceLabel(): string
    {
        return \App\Support\BudgetPaymentReference::fieldLabel($this->paymentMode);
    }

    public function creditFund(): void
    {
        if ($this->creditIdempotencyKey === '') {
            $this->creditIdempotencyKey = (string) str()->uuid();
        }
        $saved = $this->run(function (): void {
            $this->syncCreditSelections();
            $centerId = $this->intOrNull($this->centerId);
            if ($centerId === null) {
                throw ValidationException::withMessages(['center_id' => 'Select a center.']);
            }
            $payload = [
                'center_id' => $centerId,
                'amount' => $this->amount,
                'credited_on' => $this->creditDate,
                'payment_mode' => $this->paymentMode,
                'utr' => $this->paymentMode === 'cash' ? null : $this->utr,
                'remarks' => $this->remarks,
                'idempotency_key' => $this->creditIdempotencyKey,
                'credit_source' => $this->creditSource,
            ];
            if ($this->creditSource === 'direct') {
                $valid = $this->validDirectAuthorizations($centerId);
                if ($valid === []) {
                    throw ValidationException::withMessages(['direct_fund_authorization_id' => 'No Director-authorized Direct Fund Credit is available for the selected center.']);
                }
                $authorizationId = $this->intOrNull($this->authorizationId);
                if ($authorizationId === null) {
                    throw ValidationException::withMessages(['direct_fund_authorization_id' => 'Select a Director-authorized Direct Fund Credit for the selected center.']);
                }
                $payload['direct_fund_authorization_id'] = $authorizationId;
            } else {
                $requestId = $this->intOrNull($this->requestId);
                if ($requestId === null) {
                    throw ValidationException::withMessages(['fund_raise_request_id' => 'Select an approved Fund Raise Request.']);
                }
                $payload['fund_raise_request_id'] = $requestId;
            }
            app(CenterBudgetService::class)->creditFund($this->actor(), $payload, $this->uploadedDocuments());
        }, 'Company fund credited.');
        if ($saved) {
            $this->showCreditForm = false;
            $this->creditIdempotencyKey = '';
        }
    }

    public function addIncome(): void
    {
        if ($this->incomeIdempotencyKey === '') {
            $this->incomeIdempotencyKey = (string) str()->uuid();
        }
        $saved = $this->run(fn () => app(CenterBudgetService::class)->recordIncome($this->actor(), [
            'center_id' => $this->intOrNull($this->centerId),
            'amount' => $this->amount,
            'income_date' => $this->incomeDate,
            'source' => $this->incomeSource,
            'payment_mode' => $this->paymentMode,
            'reference' => $this->paymentMode === 'cash' ? null : $this->utr,
            'remarks' => $this->remarks,
            'idempotency_key' => $this->incomeIdempotencyKey,
        ], $this->uploadedDocuments()), 'Income recorded.');
        if ($saved) {
            $this->showIncomeForm = false;
            $this->incomeIdempotencyKey = '';
        }
    }

    public function requestWithdrawal(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->requestWithdrawal($this->actor(), [
            'center_id' => $this->intOrNull($this->centerId),
            'amount' => $this->amount,
            'reason' => $this->reason,
        ]), 'Withdrawal requested.');
        $this->showWithdrawalForm = false;
    }

    public function executeWithdrawal(): void
    {
        if ($this->withdrawalIdempotencyKey === '') {
            $this->withdrawalIdempotencyKey = (string) str()->uuid();
        }
        $saved = $this->run(fn () => app(CenterBudgetService::class)->executeWithdrawal($this->actor(), [
            'budget_withdrawal_request_id' => $this->intOrNull($this->withdrawalId),
            'amount' => $this->amount,
            'withdrawn_on' => $this->creditDate,
            'payment_mode' => $this->paymentMode,
            'utr' => $this->paymentMode === 'cash' ? null : $this->utr,
            'remarks' => $this->remarks,
            'idempotency_key' => $this->withdrawalIdempotencyKey,
        ]), 'Withdrawal completed.');
        if ($saved) {
            $this->withdrawalIdempotencyKey = '';
        }
    }

    public function approveWithdrawal(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->approveWithdrawal(
            $this->actor(),
            BudgetWithdrawalRequest::query()->findOrFail((int) $this->intOrNull($this->withdrawalId)),
            ['action' => 'approve', 'approved_amount' => $this->amount !== '' ? $this->amount : null, 'remarks' => $this->remarks],
        ), 'Withdrawal approved.');
    }

    public function rejectWithdrawal(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->approveWithdrawal(
            $this->actor(),
            BudgetWithdrawalRequest::query()->findOrFail((int) $this->intOrNull($this->withdrawalId)),
            ['action' => 'reject', 'remarks' => $this->remarks],
        ), 'Withdrawal rejected.');
    }

    private function fundRequest(): FundRaiseRequest
    {
        return FundRaiseRequest::query()->findOrFail((int) $this->intOrNull($this->requestId));
    }

    /**
     * @return list<UploadedFile>
     */
    private function uploadedDocuments(): array
    {
        if ($this->supportingDocument instanceof TemporaryUploadedFile || $this->supportingDocument instanceof UploadedFile) {
            return [$this->supportingDocument];
        }

        return [];
    }

    private function run(callable $callback, string $success): bool
    {
        try {
            $callback();
            $this->amount = '';
            $this->reason = '';
            $this->remarks = '';
            $this->utr = '';
            $this->supportingDocument = null;
            Notification::make()->title($success)->success()->send();

            return true;
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not complete the action.')->danger()->send();

            return false;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            Notification::make()->title('The selected fund authorization or request could not be found.')->danger()->send();

            return false;
        }
    }

    private function resetPaymentFields(): void
    {
        $this->paymentMode = 'bank_transfer';
        $this->utr = '';
    }

    private function syncCreditSelections(): void
    {
        $centerId = $this->intOrNull($this->centerId);
        if ($this->creditSource === 'direct') {
            $valid = $this->validDirectAuthorizations($centerId);
            $ids = array_map(fn (array $row): int => (int) $row['id'], $valid);
            $current = $this->intOrNull($this->authorizationId);
            if ($current !== null && in_array($current, $ids, true)) {
                $this->authorizationId = $current;

                return;
            }
            $this->authorizationId = count($ids) === 1 ? $ids[0] : null;

            return;
        }

        $valid = $this->validPendingCredits($centerId);
        $ids = array_map(fn (array $row): int => (int) $row['id'], $valid);
        $current = $this->intOrNull($this->requestId);
        if ($current !== null && in_array($current, $ids, true)) {
            $this->requestId = $current;

            return;
        }
        $this->requestId = count($ids) === 1 ? $ids[0] : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function validDirectAuthorizations(?int $centerId = null): array
    {
        $centerId ??= $this->intOrNull($this->centerId);
        if ($centerId === null) {
            return [];
        }

        return array_values(array_filter(
            app(CenterBudgetService::class)->directAuthorizations($this->actor(), $centerId),
            function (array $row) use ($centerId): bool {
                return (int) ($row['center_id'] ?? 0) === $centerId
                    && in_array($row['status'] ?? '', ['authorized', 'partially_credited'], true)
                    && \App\Support\Money::compare((string) ($row['remaining_amount'] ?? '0.00'), '0.00') > 0;
            },
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function validPendingCredits(?int $centerId = null): array
    {
        $centerId ??= $this->intOrNull($this->centerId);
        if ($centerId === null) {
            return [];
        }
        $requests = app(CenterBudgetService::class)->requests($this->actor(), $centerId);

        return array_values(array_filter(
            $requests,
            function (array $row) use ($centerId): bool {
                return (int) ($row['center_id'] ?? 0) === $centerId
                    && in_array($row['status'] ?? '', ['approved_pending_budget_credit', 'partially_credited'], true);
            },
        ));
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }
        $id = (int) $value;

        return $id > 0 ? $id : null;
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
