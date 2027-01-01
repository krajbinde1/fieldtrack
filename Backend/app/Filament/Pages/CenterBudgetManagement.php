<?php

namespace App\Filament\Pages;

use App\Models\BudgetWithdrawalRequest;
use App\Models\FundRaiseRequest;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\Budget\CenterBudgetAccess;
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

    public string $section = 'overview';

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

    public mixed $selectedFundId = null;

    public mixed $returnId = null;

    /** @var array<string, mixed> */
    public array $returnDetail = [];

    public string $creditIdempotencyKey = '';

    public string $incomeIdempotencyKey = '';

    public string $withdrawalIdempotencyKey = '';

    public string $from = '';

    public string $to = '';

    public string $ledgerType = '';

    public string $ledgerReference = '';

    public string $reviewStatus = '';

    public mixed $creditId = null;

    public string $disagreeReason = '';

    /** @var array<string, mixed> */
    public array $creditDetail = [];

    public bool $showCreditForm = false;

    public bool $showFundRaiseForm = false;

    public string $requestIdempotencyKey = '';

    public bool $showIncomeForm = false;

    public bool $showWithdrawalForm = false;

    public bool $showAuthorizationForm = false;

    public bool $showTransactionMenu = false;

    public string $popup = '';

    public string $returnDate = '';

    /** @var array<string, mixed> */
    public array $returnPreview = [];

    public $supportingDocument = null;

    public function mount(): void
    {
        if (static::class === self::class) {
            $query = request()->query();
            $tab = match ((string) ($query['tab'] ?? $query['section'] ?? 'overview')) {
                'ledger', 'budget' => 'ledger',
                'expenses', 'expense' => 'expenses',
                default => 'overview',
            };
            $this->redirect(FinancialReports::getUrl(array_filter([
                'tab' => $tab,
                'center_id' => $query['center_id'] ?? null,
                'popup' => $query['popup'] ?? null,
                'credit_id' => $query['credit_id'] ?? null,
                'return_id' => $query['return_id'] ?? null,
                'period' => $query['period'] ?? null,
                'from' => $query['from'] ?? null,
                'to' => $query['to'] ?? null,
            ], fn ($value) => $value !== null && $value !== '')), navigate: false);

            return;
        }

        $user = auth()->user();
        $centers = $user instanceof User ? app(CenterBudgetAccess::class)->centerIds($user) : [];
        $selected = $user instanceof User ? app(AdminCenterContext::class)->centerFor($user) : null;
        if ($selected) {
            $this->centerId = (int) $selected->id;
        } elseif (count($centers) === 1) {
            $this->centerId = $centers[0];
        }
        $queryCenter = request()->integer('center_id');
        if ($queryCenter > 0 && in_array($queryCenter, $centers, true)) {
            $this->centerId = $queryCenter;
        }
        $today = now('Asia/Kolkata')->toDateString();
        $this->creditDate = $today;
        $this->incomeDate = $today;
        $this->returnDate = $today;
        $this->to = $today;
        $this->section = $this->normalizeSection((string) request()->query('section', $this->section));
        $popup = (string) request()->query('popup', '');
        if (in_array($popup, ['available', 'balance', 'income', 'expenses', 'interest', 'funds', 'credit', 'return'], true)) {
            $this->popup = $popup;
        }
        $creditId = request()->integer('credit_id');
        if ($creditId > 0) {
            $this->openCreditDetails($creditId);
        }
        $returnId = request()->integer('return_id');
        if ($returnId > 0) {
            $this->openReturnDetails($returnId);
        }
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(CenterBudgetAccess::class)->canView($user);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Finance Management';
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
            'ledger' => $centerId ? $service->ledger($user, (int) $centerId, $this->from ?: null, $this->to ?: null, $this->ledgerType ?: null, $this->ledgerReference ?: null, $this->reviewStatus ?: null) : ['entries' => [], 'reservations' => [], 'summary' => []],
            'interest' => $centerId ? $service->interestStatement($user, (int) $centerId, $this->to ?: null, $this->from ?: null) : ['summary' => [], 'statement' => [], 'principal_ledger' => [], 'lots' => [], 'history' => []],
            'paid_expenses' => $centerId ? $service->paidExpenseDetail($user, (int) $centerId, $this->from ?: null, $this->to ?: null) : ['total_paid_expenses' => '0.00', 'asset_expenses' => '0.00', 'operating_expenses' => '0.00', 'entries' => []],
            'return_funds' => $centerId
                ? $service->eligibleReturnFunds((int) $centerId, $this->showWithdrawalForm && $this->returnDate !== '' ? $this->returnDate : null)
                : ($dashboard['eligible_return_funds'] ?? []),
            'uses_admin_tabs' => $user->isAdmin(),
            'all_centers_label' => ($user->isAdmin() || $user->isDirector()) ? 'All Centers' : 'All assigned centers',
        ];
    }

    public function openFundRaiseForm(): void
    {
        $this->closeModals();
        $this->showFundRaiseForm = true;
        if ($this->requestIdempotencyKey === '') {
            $this->requestIdempotencyKey = (string) str()->uuid();
        }
    }

    public function openTransactionMenu(): void
    {
        $this->closeModals();
        $this->showTransactionMenu = true;
    }

    public function openPopup(string $popup): void
    {
        $this->closeModals();
        $this->popup = $popup;
    }

    public function closePopup(): void
    {
        $this->popup = '';
        $this->creditDetail = [];
        $this->returnDetail = [];
        $this->disagreeReason = '';
    }

    public function openReturnDetails(int $returnId): void
    {
        $this->closeModals();
        $this->returnId = $returnId;
        $this->popup = 'return';
        $this->disagreeReason = '';
        try {
            $this->returnDetail = app(CenterBudgetService::class)->returnDetail(
                $this->actor(),
                \App\Models\CenterBudgetWithdrawal::query()->findOrFail($returnId),
            );
        } catch (ValidationException $exception) {
            $this->returnDetail = ['error' => collect($exception->errors())->flatten()->first()];
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->returnDetail = ['error' => 'The selected fund return could not be found.'];
        }
    }

    public function agreeReturn(): void
    {
        $this->submitReturnResponse('agree');
    }

    public function disagreeReturn(): void
    {
        $this->submitReturnResponse('disagree');
    }

    private function submitReturnResponse(string $response): void
    {
        $returnId = $this->intOrNull($this->returnId);
        if ($returnId === null) {
            return;
        }
        $saved = $this->run(function () use ($returnId, $response): void {
            app(CenterBudgetService::class)->acknowledgeFundReturn(
                $this->actor(),
                \App\Models\CenterBudgetWithdrawal::query()->findOrFail($returnId),
                ['response' => $response, 'reason' => $this->disagreeReason],
            );
        }, $response === 'agree' ? 'Fund return acknowledged.' : 'Fund return disputed.');
        if ($saved) {
            $this->openReturnDetails($returnId);
        }
    }

    public function refreshReturnPreview(): void
    {
        $centerId = $this->intOrNull($this->centerId);
        if ($centerId === null || $this->amount === '' || $this->selectedFundId === null || $this->selectedFundId === '') {
            $this->returnPreview = [];

            return;
        }
        try {
            $this->returnPreview = app(CenterBudgetService::class)->previewReturn(
                $this->actor(),
                $centerId,
                $this->amount,
                $this->returnDate !== '' ? $this->returnDate : $this->creditDate,
                $this->selectedFundId,
            );
        } catch (ValidationException $exception) {
            $this->returnPreview = ['error' => collect($exception->errors())->flatten()->first()];
        }
    }

    public function updatedAmount(): void
    {
        if ($this->showWithdrawalForm) {
            $this->refreshReturnPreview();
        }
    }

    public function updatedReturnDate(): void
    {
        if ($this->showWithdrawalForm) {
            $this->refreshReturnPreview();
        }
    }

    public function updatedSelectedFundId(): void
    {
        if ($this->showWithdrawalForm) {
            $this->refreshReturnPreview();
        }
    }

    public function openTransaction(string $type): void
    {
        $this->closeModals();
        if ($type === 'credit') {
            $this->openCreditForm();

            return;
        }
        if ($type === 'income') {
            $this->openIncomeForm();

            return;
        }
        if ($type === 'return') {
            $this->showWithdrawalForm = true;
            $this->resetPaymentFields();
            $this->selectedFundId = null;
            $this->returnDate = $this->returnDate !== '' ? $this->returnDate : now('Asia/Kolkata')->toDateString();
            if ($this->withdrawalIdempotencyKey === '') {
                $this->withdrawalIdempotencyKey = (string) str()->uuid();
            }
        }
    }

    public function openLedgerType(string $type = ''): void
    {
        $this->section = 'ledger';
        $this->ledgerType = $type;
        $this->closeModals();
    }

    public function closeModals(): void
    {
        $this->showFundRaiseForm = false;
        $this->showTransactionMenu = false;
        $this->closeTransactionForms();
        $this->showAuthorizationForm = false;
        $this->popup = '';
        $this->returnPreview = [];
    }

    public function updatedSection(string $value): void
    {
        $this->section = $this->normalizeSection($value);
        $this->closeModals();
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
        $this->closeTransactionForms();
        $this->showCreditForm = true;
        $this->resetPaymentFields();
        if ($this->creditIdempotencyKey === '') {
            $this->creditIdempotencyKey = (string) str()->uuid();
        }
        $this->syncCreditSelections();
    }

    public function openIncomeForm(): void
    {
        $this->closeTransactionForms();
        $this->showIncomeForm = true;
        $this->resetPaymentFields();
        if ($this->incomeIdempotencyKey === '') {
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

    public function openCreditDetails(int $creditId): void
    {
        $this->closeModals();
        $this->creditId = $creditId;
        $this->popup = 'credit';
        $this->disagreeReason = '';
        try {
            $this->creditDetail = app(CenterBudgetService::class)->creditDetail(
                $this->actor(),
                \App\Models\CenterFundCredit::query()->findOrFail($creditId),
            );
        } catch (ValidationException $exception) {
            $this->creditDetail = ['error' => collect($exception->errors())->flatten()->first()];
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->creditDetail = ['error' => 'The selected fund credit could not be found.'];
        }
    }

    public function agreeCredit(): void
    {
        $this->submitCreditResponse('agree');
    }

    public function disagreeCredit(): void
    {
        $this->submitCreditResponse('disagree');
    }

    private function submitCreditResponse(string $response): void
    {
        $creditId = $this->intOrNull($this->creditId);
        if ($creditId === null) {
            return;
        }
        $saved = $this->run(function () use ($creditId, $response): void {
            app(CenterBudgetService::class)->acknowledgeFundCredit(
                $this->actor(),
                \App\Models\CenterFundCredit::query()->findOrFail($creditId),
                ['response' => $response, 'reason' => $this->disagreeReason],
            );
        }, $response === 'agree' ? 'Fund credit acknowledged.' : 'Fund credit disputed.');
        if ($saved) {
            $this->openCreditDetails($creditId);
        }
    }

    public function creditFund(): void
    {
        if ($this->creditIdempotencyKey === '') {
            $this->creditIdempotencyKey = (string) str()->uuid();
        }
        $saved = $this->run(function (): void {
            $centerId = $this->intOrNull($this->centerId);
            if ($centerId === null) {
                throw ValidationException::withMessages(['center_id' => 'Select a center.']);
            }
            app(CenterBudgetService::class)->creditFund($this->actor(), [
                'center_id' => $centerId,
                'amount' => $this->amount,
                'credited_on' => $this->creditDate,
                'payment_mode' => $this->paymentMode,
                'utr' => $this->paymentMode === 'cash' ? null : $this->utr,
                'remarks' => $this->remarks,
                'idempotency_key' => $this->creditIdempotencyKey,
            ], $this->uploadedDocuments());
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
        $saved = $this->run(fn () => app(CenterBudgetService::class)->requestWithdrawal($this->actor(), [
            'center_id' => $this->intOrNull($this->centerId),
            'amount' => $this->amount,
            'reason' => $this->reason,
        ]), 'Fund return requested.');
        if ($saved) {
            $this->showWithdrawalForm = false;
        }
    }

    public function executeWithdrawal(): void
    {
        if ($this->withdrawalIdempotencyKey === '') {
            $this->withdrawalIdempotencyKey = (string) str()->uuid();
        }
        $saved = $this->run(function (): void {
            $this->refreshReturnPreview();
            if (! empty($this->returnPreview['error'])) {
                throw ValidationException::withMessages(['amount' => (string) $this->returnPreview['error']]);
            }
            app(CenterBudgetService::class)->returnFund($this->actor(), [
                'center_id' => $this->intOrNull($this->centerId),
                'fund_id' => $this->selectedFundId,
                'amount' => $this->amount,
                'withdrawn_on' => $this->returnDate !== '' ? $this->returnDate : $this->creditDate,
                'payment_mode' => $this->paymentMode,
                'utr' => $this->paymentMode === 'cash' ? null : $this->utr,
                'remarks' => $this->remarks,
                'idempotency_key' => $this->withdrawalIdempotencyKey,
            ]);
        }, 'Fund return completed.');
        if ($saved) {
            $this->withdrawalIdempotencyKey = '';
            $this->showWithdrawalForm = false;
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

    private function closeTransactionForms(): void
    {
        $this->showCreditForm = false;
        $this->showIncomeForm = false;
        $this->showWithdrawalForm = false;
    }

    private function normalizeSection(string $section): string
    {
        return match ($section) {
            'ledger' => $section,
            default => 'overview',
        };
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

    protected function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }
        $id = (int) $value;

        return $id > 0 ? $id : null;
    }

    protected function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
