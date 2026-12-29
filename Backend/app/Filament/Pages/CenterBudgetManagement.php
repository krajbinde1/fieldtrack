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
use Illuminate\Validation\ValidationException;

class CenterBudgetManagement extends Page
{
    protected static ?string $slug = 'center-budget';

    protected static ?string $title = 'Center Budget & Fund Management';

    protected static ?string $navigationLabel = 'Center Budget & Fund Management';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.center-budget-management';

    public string $section = 'dashboard';

    public ?int $centerId = null;

    public string $amount = '';

    public string $reason = '';

    public string $recommendedAmount = '';

    public string $approvedAmount = '';

    public string $creditDate = '';

    public string $utr = '';

    public string $remarks = '';

    public string $incomeSource = '';

    public string $incomeDate = '';

    public ?int $requestId = null;

    public ?int $withdrawalId = null;

    public string $from = '';

    public string $to = '';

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
        $user = auth()->user();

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
        $dashboard = $service->dashboard($user, $this->centerId);
        $centerId = $this->centerId ?? ($dashboard['selected_center_id'] ?? null);

        return [
            'dashboard' => $dashboard,
            'requests' => $service->requests($user, $centerId),
            'credits' => $service->credits($user, $centerId),
            'withdrawals' => $service->withdrawalRequests($user, $centerId),
            'ledger' => $centerId ? $service->ledger($user, (int) $centerId, $this->from ?: null, $this->to ?: null) : ['entries' => [], 'reservations' => []],
            'interest' => $centerId ? $service->interestStatement($user, (int) $centerId) : ['summary' => [], 'principal_ledger' => [], 'lots' => []],
            'report' => app(CenterBudgetReportService::class)->report($user, array_filter([
                'center_id' => $centerId,
                'from' => $this->from ?: null,
                'to' => $this->to ?: null,
            ])),
            'reconciliation' => ($user->isAdmin() || $user->isDirector() || $user->isFinanceTeam())
                ? $service->reconciliation($user, $centerId)
                : ['centers' => []],
        ];
    }

    public function requestFund(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->requestFunds($this->actor(), [
            'center_id' => $this->centerId,
            'amount' => $this->amount,
            'reason' => $this->reason,
        ]), 'Fund requirement submitted.');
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

    public function creditFund(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->creditApprovedFund($this->actor(), [
            'fund_raise_request_id' => $this->requestId,
            'amount' => $this->amount,
            'credited_on' => $this->creditDate,
            'utr' => $this->utr,
            'remarks' => $this->remarks,
        ]), 'Company fund credited.');
    }

    public function addIncome(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->recordIncome($this->actor(), [
            'center_id' => $this->centerId,
            'amount' => $this->amount,
            'income_date' => $this->incomeDate,
            'source' => $this->incomeSource,
            'reference' => $this->utr,
            'remarks' => $this->remarks,
        ]), 'Income recorded.');
    }

    public function requestWithdrawal(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->requestWithdrawal($this->actor(), [
            'center_id' => $this->centerId,
            'amount' => $this->amount,
            'reason' => $this->reason,
        ]), 'Withdrawal requested.');
    }

    public function executeWithdrawal(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->executeWithdrawal($this->actor(), [
            'budget_withdrawal_request_id' => $this->withdrawalId,
            'amount' => $this->amount,
            'withdrawn_on' => $this->creditDate,
            'utr' => $this->utr,
            'remarks' => $this->remarks,
        ]), 'Withdrawal completed.');
    }

    public function approveWithdrawal(): void
    {
        $this->run(fn () => app(CenterBudgetService::class)->approveWithdrawal(
            $this->actor(),
            BudgetWithdrawalRequest::query()->findOrFail((int) $this->withdrawalId),
            ['action' => 'approve', 'approved_amount' => $this->amount !== '' ? $this->amount : null, 'remarks' => $this->remarks],
        ), 'Withdrawal approved.');
    }

    private function fundRequest(): FundRaiseRequest
    {
        return FundRaiseRequest::query()->findOrFail((int) $this->requestId);
    }

    private function run(callable $callback, string $success): void
    {
        try {
            $callback();
            $this->amount = '';
            $this->reason = '';
            $this->remarks = '';
            $this->utr = '';
            Notification::make()->title($success)->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not complete the action.')->danger()->send();
        }
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
