<?php

namespace App\Services\Budget;

use App\Enums\CenterIncomeStatus;
use App\Models\BudgetWithdrawalRequest;
use App\Models\Center;
use App\Models\CenterBudget;
use App\Models\CenterBudgetReversal;
use App\Models\CenterBudgetSetting;
use App\Models\CenterBudgetWithdrawal;
use App\Models\CenterBudgetWithdrawalAcknowledgement;
use App\Models\CenterDirectFundAuthorization;
use App\Models\CenterFundCredit;
use App\Models\CenterFundCreditAcknowledgement;
use App\Models\CenterIncome;
use App\Models\CenterInterestPaymentAllocation;
use App\Models\CenterInterestSettlement;
use App\Models\CenterPrincipalRepayment;
use App\Models\ExpenseClaim;
use App\Models\FundRaiseDirectorApproval;
use App\Models\FundRaiseRequest;
use App\Models\FundRaiseRequestEvent;
use App\Models\User;
use App\Services\Expenses\ExpenseApproverResolver;
use App\Services\Finance\CenterIncomeAttachmentService;
use App\Support\AttendanceCalendar;
use App\Support\BudgetPaymentReference;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CenterBudgetService
{
    public function __construct(
        private readonly CenterBudgetAccess $access,
        private readonly CenterBudgetCalculator $calculator,
        private readonly CenterBudgetLedger $ledger,
        private readonly CenterBudgetNotifier $notifier,
        private readonly CenterBudgetReservationService $reservations,
        private readonly ExpenseApproverResolver $approvers,
        private readonly CenterIncomeAttachmentService $attachments,
        private readonly UnifiedBudgetLedgerService $unifiedLedger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(User $user, ?int $centerId = null, ?string $asOf = null): array
    {
        $this->access->assertView($user);
        $ids = $this->access->centerIds($user);
        if ($centerId !== null) {
            $this->access->assertCenter($user, $centerId);
            $ids = [$centerId];
        } elseif (count($ids) === 1) {
            $centerId = $ids[0];
        }
        $centers = [];
        foreach ($ids as $id) {
            $centers[] = $this->calculator->snapshot($id, $asOf) + [
                'center_name' => Center::query()->whereKey($id)->value('name'),
            ];
        }
        $selected = $centerId !== null ? $this->calculator->snapshot($centerId, $asOf) : $this->consolidate($centers);

        return [
            'centers' => Center::query()->whereIn('id', $ids === [] ? [-1] : $ids)->orderBy('name')->get(['id', 'name']),
            'selected_center_id' => $centerId,
            'auto_selected' => count($ids) === 1,
            'summary' => $selected,
            'center_summaries' => $centers,
            'actions' => $this->actions($user),
            'eligible_return_funds' => $centerId !== null ? $this->eligibleReturnFunds($centerId, $asOf) : [],
            'settings' => [
                'cutover_date' => $this->calculator->cutoverDate(),
                'enforcement_enabled' => CenterBudgetSetting::current()->budget_enforcement_enabled,
                'expense_interest_disabled' => $this->calculator->expenseInterestDisabled(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function requestFunds(User $user, array $payload): array
    {
        abort_unless($this->access->fundRequestWorkflowEnabled(), 403, 'Fund Raise Request workflow is currently disabled.');
        abort_unless($this->access->canRequestFunds($user), 403);
        $centerId = $this->resolveCenterId($user, $payload['center_id'] ?? null);
        $this->access->assertCenter($user, $centerId);
        $amount = $this->money($payload['amount'] ?? $payload['requested_amount'] ?? null, 'amount');
        $reason = trim((string) (($payload['remarks'] ?? '') !== '' && $payload['remarks'] !== null ? $payload['remarks'] : ($payload['reason'] ?? '')));
        if ($reason === '') {
            throw ValidationException::withMessages(['remarks' => 'Enter remarks for the fund raise request.']);
        }
        $key = $this->nullable($payload['idempotency_key'] ?? null);
        $coordinatorInitiated = $user->isCenterCoordinator();

        return DB::transaction(function () use ($user, $centerId, $amount, $reason, $key, $coordinatorInitiated): array {
            if ($key !== null) {
                $existing = FundRaiseRequest::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof FundRaiseRequest) {
                    return $this->requestPayload($existing);
                }
            }
            $duplicate = FundRaiseRequest::query()
                ->where('center_id', $centerId)
                ->where('requested_by', $user->id)
                ->where('requested_amount', $amount)
                ->where('reason', $reason)
                ->whereIn('status', [
                    'pending_center_coordinator',
                    'pending_director_approval',
                    'approved_pending_budget_credit',
                    'partially_credited',
                    'returned_for_correction',
                ])
                ->lockForUpdate()
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['amount' => 'A matching fund raise request is already open for this center.']);
            }
            $center = Center::query()->findOrFail($centerId);
            $directors = $coordinatorInitiated
                ? $this->approvers->directors($center, (int) $user->id)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all()
                : null;
            $request = FundRaiseRequest::query()->create([
                'center_id' => $centerId,
                'reference' => $this->nextReference('FR'),
                'status' => $coordinatorInitiated ? 'pending_director_approval' : 'pending_center_coordinator',
                'requested_amount' => $amount,
                'recommended_amount' => $coordinatorInitiated ? $amount : null,
                'reason' => $reason,
                'requested_by' => $user->id,
                'coordinator_user_id' => $coordinatorInitiated ? $user->id : null,
                'coordinator_remarks' => $coordinatorInitiated ? $reason : null,
                'required_director_user_ids' => $directors,
                'submitted_to_director_at' => $coordinatorInitiated ? now() : null,
                'idempotency_key' => $key,
            ]);
            $this->event($request, $user, 'requested', $reason);
            if ($coordinatorInitiated) {
                $this->event($request->fresh(), $user, 'submitted_to_director', $reason);
                $this->notifier->submittedToDirector($center, (int) $request->id, $amount);
            } else {
                $this->notifier->fundRequirement($center, (int) $request->id, $amount);
            }

            return $this->requestPayload($request->fresh(['events', 'center']));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function coordinatorReview(User $user, FundRaiseRequest $request, array $payload): array
    {
        abort_unless($this->access->fundRequestWorkflowEnabled(), 403, 'Fund Raise Request workflow is currently disabled.');
        abort_unless($this->access->canCoordinate($user), 403);
        $this->access->assertCenter($user, (int) $request->center_id);
        $action = (string) ($payload['action'] ?? 'submit');
        $remarks = $this->nullable($payload['remarks'] ?? $payload['reason'] ?? null);

        return DB::transaction(function () use ($user, $request, $action, $remarks, $payload): array {
            $request = FundRaiseRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'pending_center_coordinator' && $request->status !== 'returned_for_correction') {
                throw ValidationException::withMessages(['status' => 'This fund request is not awaiting coordinator review.']);
            }
            if ((int) $request->requested_by === (int) $user->id) {
                throw ValidationException::withMessages(['status' => 'A coordinator-initiated fund raise request does not need a second coordinator approval.']);
            }
            if (in_array($action, ['reject', 'return'], true) && ($remarks === null || $remarks === '')) {
                throw ValidationException::withMessages(['remarks' => 'Enter a reason.']);
            }
            $center = Center::query()->findOrFail($request->center_id);
            if ($action === 'reject') {
                $request->update(['status' => 'rejected', 'coordinator_user_id' => $user->id, 'coordinator_remarks' => $remarks]);
                $this->event($request, $user, 'rejected', $remarks);
                $this->notifier->requestRejected($center, (int) $request->id, (string) $remarks);

                return $this->requestPayload($request->fresh(['events', 'center']));
            }
            if ($action === 'return') {
                $request->update(['status' => 'returned_for_correction', 'coordinator_user_id' => $user->id, 'coordinator_remarks' => $remarks]);
                $this->event($request, $user, 'returned', $remarks);
                $this->notifier->requestReturned($center, (int) $request->id, (string) $remarks);

                return $this->requestPayload($request->fresh(['events', 'center']));
            }
            $recommended = $this->money($payload['recommended_amount'] ?? $payload['amount'] ?? $request->requested_amount, 'recommended_amount');
            $directors = $this->approvers->directors($center, (int) $request->requested_by)
                ->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
            $request->update([
                'status' => 'pending_director_approval',
                'recommended_amount' => $recommended,
                'coordinator_user_id' => $user->id,
                'coordinator_remarks' => $remarks,
                'required_director_user_ids' => $directors,
                'submitted_to_director_at' => now(),
            ]);
            $this->event($request->fresh(), $user, 'submitted_to_director', $remarks);
            $this->notifier->submittedToDirector($center, (int) $request->id, $recommended);

            return $this->requestPayload($request->fresh(['events', 'center', 'directorApprovals']));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function directorDecide(User $user, FundRaiseRequest $request, array $payload): array
    {
        abort_unless($this->access->fundRequestWorkflowEnabled(), 403, 'Fund Raise Request workflow is currently disabled.');
        abort_unless($this->access->canApprove($user), 403);
        $this->access->assertCenter($user, (int) $request->center_id);
        $action = (string) ($payload['action'] ?? 'approve');
        $remarks = $this->nullable($payload['remarks'] ?? $payload['reason'] ?? null);

        return DB::transaction(function () use ($user, $request, $action, $remarks, $payload): array {
            $request = FundRaiseRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'pending_director_approval') {
                throw ValidationException::withMessages(['status' => 'This fund request is not awaiting Director approval.']);
            }
            $center = Center::query()->findOrFail($request->center_id);
            if ($action === 'reject') {
                if ($remarks === null || $remarks === '') {
                    throw ValidationException::withMessages(['remarks' => 'A rejection reason is required.']);
                }
                $request->update(['status' => 'rejected', 'director_remarks' => $remarks]);
                FundRaiseDirectorApproval::query()->updateOrCreate(
                    ['fund_raise_request_id' => $request->id, 'director_user_id' => $user->id],
                    ['action' => 'rejected', 'remarks' => $remarks, 'acted_at' => now()],
                );
                $this->event($request, $user, 'rejected', $remarks);
                $this->notifier->requestRejected($center, (int) $request->id, $remarks);

                return $this->requestPayload($request->fresh(['events', 'center', 'directorApprovals']));
            }
            $approved = $this->money($payload['approved_amount'] ?? $payload['amount'] ?? $request->recommended_amount ?? $request->requested_amount, 'approved_amount');
            FundRaiseDirectorApproval::query()->updateOrCreate(
                ['fund_raise_request_id' => $request->id, 'director_user_id' => $user->id],
                ['action' => 'approved', 'approved_amount' => $approved, 'remarks' => $remarks, 'acted_at' => now()],
            );
            $this->event($request, $user, 'director_approved', $remarks);
            $required = array_values(array_map('intval', $request->required_director_user_ids ?? []));
            if ($required === []) {
                $required = $this->approvers->directors($center, (int) $request->requested_by)
                    ->pluck('id')->map(fn ($id): int => (int) $id)->all();
                $request->update(['required_director_user_ids' => $required]);
            }
            $approvedIds = FundRaiseDirectorApproval::query()
                ->where('fund_raise_request_id', $request->id)
                ->where('action', 'approved')
                ->pluck('director_user_id')
                ->map(fn ($id): int => (int) $id)
                ->all();
            $pending = array_diff($required, $approvedIds);
            if ($pending !== [] && ! $user->isAdmin()) {
                return $this->requestPayload($request->fresh(['events', 'center', 'directorApprovals']));
            }
            $finalAmount = FundRaiseDirectorApproval::query()
                ->where('fund_raise_request_id', $request->id)
                ->where('action', 'approved')
                ->orderBy('id')
                ->value('approved_amount') ?? $approved;
            $request->update([
                'status' => 'approved_pending_budget_credit',
                'approved_amount' => $finalAmount,
                'approved_at' => now(),
                'director_remarks' => $remarks,
            ]);
            $this->event($request->fresh(), $user, 'approved_pending_credit', $remarks);
            $this->notifier->requestApproved($center, (int) $request->id, Money::decimal($finalAmount));

            return $this->requestPayload($request->fresh(['events', 'center', 'directorApprovals']));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function creditFund(User $user, array $payload, array $documents = []): array
    {
        return $this->creditAssignedCenter($user, $payload, $documents);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<UploadedFile>  $documents
     * @return array<string, mixed>
     */
    public function creditAssignedCenter(User $user, array $payload, array $documents = []): array
    {
        abort_unless($this->access->canCredit($user), 403);
        $centerId = $this->resolveCenterId($user, $payload['center_id'] ?? null);
        $this->access->assertCenter($user, $centerId);
        $amount = $this->money($payload['amount'] ?? $payload['credit_amount'] ?? null, 'amount');
        $date = $this->date($payload['credited_on'] ?? $payload['credit_date'] ?? null, 'credited_on');
        $paymentMode = $this->paymentMode($payload['payment_mode'] ?? null);
        $utr = BudgetPaymentReference::resolve($payload + ['payment_mode' => $paymentMode]);
        $remarks = $this->nullable($payload['remarks'] ?? null);
        $key = $this->nullable($payload['idempotency_key'] ?? null);

        return DB::transaction(function () use ($user, $centerId, $amount, $date, $utr, $paymentMode, $remarks, $key, $documents): array {
            if ($key !== null) {
                $existing = CenterFundCredit::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof CenterFundCredit) {
                    return $this->creditPayload($this->loadCreditRelations($existing));
                }
            }
            $credit = $this->postFundCredit($user, $centerId, $amount, $date, $utr, $paymentMode, $remarks, $key, $documents, null, null);
            if (! $credit->wasRecentlyCreated) {
                return $this->creditPayload($this->loadCreditRelations($credit));
            }
            $center = Center::query()->findOrFail($centerId);
            $this->notifier->fundCreditPosted($center, $this->loadCreditRelations($credit->fresh()), $user);

            return $this->creditPayload($this->loadCreditRelations($credit->fresh()));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<UploadedFile>  $documents
     * @return array<string, mixed>
     */
    public function creditApprovedFund(User $user, array $payload, array $documents = []): array
    {
        abort_unless($this->access->canCredit($user), 403);
        $requestId = (int) ($payload['fund_raise_request_id'] ?? $payload['request_id'] ?? 0);
        if ($requestId <= 0) {
            throw ValidationException::withMessages(['fund_raise_request_id' => 'Select an approved Fund Raise Request.']);
        }
        $amount = $this->money($payload['amount'] ?? $payload['credit_amount'] ?? null, 'amount');
        $date = $this->date($payload['credited_on'] ?? $payload['credit_date'] ?? null, 'credited_on');
        $paymentMode = $this->paymentMode($payload['payment_mode'] ?? null);
        $utr = BudgetPaymentReference::resolve($payload + ['payment_mode' => $paymentMode]);
        $remarks = $this->nullable($payload['remarks'] ?? null);
        $key = $this->nullable($payload['idempotency_key'] ?? null);

        return DB::transaction(function () use ($user, $requestId, $amount, $date, $utr, $paymentMode, $remarks, $key, $documents): array {
            if ($key !== null) {
                $existing = CenterFundCredit::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof CenterFundCredit) {
                    return $this->creditPayload($existing);
                }
            }
            $request = FundRaiseRequest::query()->whereKey($requestId)->lockForUpdate()->first();
            if (! $request instanceof FundRaiseRequest) {
                throw ValidationException::withMessages(['fund_raise_request_id' => 'Select an approved Fund Raise Request.']);
            }
            $this->access->assertCenter($user, (int) $request->center_id);
            if (! in_array($request->status, ['approved_pending_budget_credit', 'partially_credited'], true)) {
                throw ValidationException::withMessages(['fund_raise_request_id' => 'Finance can credit only an approved Fund Raise Request.']);
            }
            $remaining = $request->remainingApproved();
            if (Money::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages(['amount' => 'The credited amount must not exceed the remaining approved amount.']);
            }
            $credit = $this->postFundCredit($user, (int) $request->center_id, $amount, $date, $utr, $paymentMode, $remarks, $key, $documents, $request->id, null);
            if (! $credit->wasRecentlyCreated) {
                return $this->creditPayload($credit);
            }
            $credited = Money::add($request->credited_amount, $amount);
            $status = Money::compare($credited, $request->approved_amount) >= 0 ? 'budget_credited' : 'partially_credited';
            $request->update([
                'credited_amount' => $credited,
                'status' => $status,
                'credited_at' => $status === 'budget_credited' ? now() : $request->credited_at,
            ]);
            $this->event($request->fresh(), $user, 'budget_credited', $remarks);
            $center = Center::query()->findOrFail($request->center_id);
            $this->notifier->budgetCredited($center, (int) $request->id, $amount);

            return $this->creditPayload($credit->fresh()) + ['request' => $this->requestPayload($request->fresh(['events']))];
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function authorizeDirectFund(User $user, array $payload): array
    {
        abort_unless($this->access->fundRequestWorkflowEnabled(), 403, 'Fund Raise Request workflow is currently disabled.');
        abort_unless($this->access->canAuthorizeDirectFund($user), 403);
        $centerId = $this->resolveCenterId($user, $payload['center_id'] ?? null);
        $this->access->assertCenter($user, $centerId);
        $amount = $this->money($payload['amount'] ?? null, 'amount');
        $reason = trim((string) ($payload['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Enter the Director authorization reason.']);
        }
        $remarks = $this->nullable($payload['remarks'] ?? null);
        $key = $this->nullable($payload['idempotency_key'] ?? null);

        return DB::transaction(function () use ($user, $centerId, $amount, $reason, $remarks, $key): array {
            if ($key !== null) {
                $existing = CenterDirectFundAuthorization::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof CenterDirectFundAuthorization) {
                    return $this->authorizationPayload($existing);
                }
            }
            $authorization = CenterDirectFundAuthorization::query()->create([
                'center_id' => $centerId,
                'reference' => $this->nextReference('DA'),
                'status' => 'authorized',
                'amount' => $amount,
                'credited_amount' => '0.00',
                'reason' => $reason,
                'remarks' => $remarks,
                'authorized_by' => $user->id,
                'authorized_at' => now(),
                'idempotency_key' => $key,
            ]);

            return $this->authorizationPayload($authorization);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<UploadedFile>  $documents
     * @return array<string, mixed>
     */
    public function creditDirectFund(User $user, array $payload, array $documents = []): array
    {
        abort_unless($this->access->canCredit($user), 403);
        $authorizationId = (int) ($payload['direct_fund_authorization_id'] ?? 0);
        if ($authorizationId <= 0) {
            throw ValidationException::withMessages(['direct_fund_authorization_id' => 'Select a Director-authorized Direct Fund Credit for the selected center.']);
        }
        $centerId = (int) ($payload['center_id'] ?? 0);
        $amount = $this->money($payload['amount'] ?? $payload['credit_amount'] ?? null, 'amount');
        $date = $this->date($payload['credited_on'] ?? $payload['credit_date'] ?? null, 'credited_on');
        $paymentMode = $this->paymentMode($payload['payment_mode'] ?? null);
        $utr = BudgetPaymentReference::resolve($payload + ['payment_mode' => $paymentMode]);
        $remarks = $this->nullable($payload['remarks'] ?? null);
        $key = $this->nullable($payload['idempotency_key'] ?? null);

        return DB::transaction(function () use ($user, $authorizationId, $centerId, $amount, $date, $utr, $paymentMode, $remarks, $key, $documents): array {
            if ($key !== null) {
                $existing = CenterFundCredit::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof CenterFundCredit) {
                    return $this->creditPayload($existing);
                }
            }
            $authorization = CenterDirectFundAuthorization::query()->whereKey($authorizationId)->lockForUpdate()->first();
            if (! $authorization instanceof CenterDirectFundAuthorization) {
                throw ValidationException::withMessages(['direct_fund_authorization_id' => 'Select a Director-authorized Direct Fund Credit for the selected center.']);
            }
            $this->access->assertCenter($user, (int) $authorization->center_id);
            if ($centerId > 0 && $centerId !== (int) $authorization->center_id) {
                throw ValidationException::withMessages(['direct_fund_authorization_id' => 'The selected Direct Fund Authorization does not belong to the selected center.']);
            }
            if (! in_array($authorization->status, ['authorized', 'partially_credited'], true)) {
                throw ValidationException::withMessages(['direct_fund_authorization_id' => 'Finance can credit only a Director-authorized Direct Fund Credit.']);
            }
            if (Money::compare($amount, $authorization->remainingAmount()) > 0) {
                throw ValidationException::withMessages(['amount' => 'The credited amount must not exceed the remaining authorized amount.']);
            }
            $credit = $this->postFundCredit($user, (int) $authorization->center_id, $amount, $date, $utr, $paymentMode, $remarks, $key, $documents, null, $authorization->id);
            if (! $credit->wasRecentlyCreated) {
                return $this->creditPayload($credit);
            }
            $credited = Money::add($authorization->credited_amount, $amount);
            $status = Money::compare($credited, $authorization->amount) >= 0 ? 'credited' : 'partially_credited';
            $authorization->update([
                'credited_amount' => $credited,
                'status' => $status,
            ]);
            $center = Center::query()->findOrFail($authorization->center_id);
            $this->notifier->budgetCredited($center, (int) $authorization->id, $amount);

            return $this->creditPayload($credit->fresh()) + ['authorization' => $this->authorizationPayload($authorization->fresh())];
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<UploadedFile>  $documents
     * @return array<string, mixed>
     */
    public function recordIncome(User $user, array $payload, array $documents = []): array
    {
        abort_unless($this->access->canRecordIncome($user), 403);
        $centerId = $this->resolveCenterId($user, $payload['center_id'] ?? null);
        $this->access->assertCenter($user, $centerId);
        $amount = $this->money($payload['amount'] ?? null, 'amount');
        $date = $this->date($payload['income_date'] ?? $payload['received_on'] ?? null, 'income_date');
        $source = trim((string) ($payload['source'] ?? $payload['category'] ?? ''));
        if ($source === '') {
            throw ValidationException::withMessages(['source' => 'Enter the income source.']);
        }
        $paymentMode = $this->paymentMode($payload['payment_mode'] ?? null);
        $reference = BudgetPaymentReference::resolve($payload + ['payment_mode' => $paymentMode], 'reference');
        $remarks = $this->nullable($payload['remarks'] ?? $payload['description'] ?? null);
        $key = $this->nullable($payload['idempotency_key'] ?? null);

        return DB::transaction(function () use ($user, $centerId, $amount, $date, $source, $reference, $paymentMode, $remarks, $key, $documents): array {
            if ($key !== null) {
                $existing = CenterIncome::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof CenterIncome) {
                    return $existing->toApiArray();
                }
            }
            $income = CenterIncome::query()->create([
                'center_id' => $centerId,
                'amount' => $amount,
                'income_date' => $date,
                'category' => $source,
                'payment_mode' => $paymentMode,
                'reference' => $reference,
                'description' => $remarks,
                'status' => CenterIncomeStatus::Verified->value,
                'created_by_user_id' => $user->id,
                'idempotency_key' => $key,
            ]);
            $stored = $this->attachments->storeMany($income, $documents);
            if ($stored !== []) {
                $income->update(['documents' => $stored]);
            }
            $budget = CenterBudget::query()->where('center_id', $centerId)->first();
            if ($budget instanceof CenterBudget && $budget->isActive()) {
                CenterBudget::query()->where('center_id', $centerId)->lockForUpdate()->first();
                $this->ledger->postBudget(
                    $centerId,
                    $date,
                    'income_credit',
                    (string) ($income->reference ?: 'INC-'.$income->id),
                    'Income received: '.$source,
                    '0.00',
                    $amount,
                    CenterIncome::class,
                    (int) $income->id,
                    'income:'.$income->id,
                    $user,
                );
            }
            $center = Center::query()->findOrFail($centerId);
            $this->notifier->incomeRecorded($center, (int) $income->id, $amount);

            return $income->fresh()->toApiArray();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function requestWithdrawal(User $user, array $payload): array
    {
        abort_unless($this->access->canRequestWithdrawal($user), 403);
        $centerId = $this->resolveCenterId($user, $payload['center_id'] ?? null);
        $this->access->assertCenter($user, $centerId);
        $amount = $this->money($payload['amount'] ?? null, 'amount');
        $reason = trim((string) ($payload['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Enter the withdrawal reason.']);
        }
        $key = $this->nullable($payload['idempotency_key'] ?? null);

        return DB::transaction(function () use ($user, $centerId, $amount, $reason, $key): array {
            if ($key !== null) {
                $existing = BudgetWithdrawalRequest::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof BudgetWithdrawalRequest) {
                    return $this->withdrawalRequestPayload($existing);
                }
            }
            $snapshot = $this->calculator->snapshot($centerId);
            $available = $snapshot['actual_available_budget'] ?? $snapshot['available_budget'];
            if (Money::compare($amount, $available) > 0) {
                throw ValidationException::withMessages(['amount' => 'Return cannot exceed the available fund.']);
            }
            $liability = $snapshot['balance_outstanding'] ?? Money::add($snapshot['outstanding_company_principal'], $snapshot['outstanding_accrued_interest']);
            if (Money::compare($amount, $liability) > 0) {
                throw ValidationException::withMessages(['amount' => 'Return cannot exceed the outstanding principal and interest.']);
            }
            $directorAuthored = $user->isDirector();
            $request = BudgetWithdrawalRequest::query()->create([
                'center_id' => $centerId,
                'reference' => $this->nextReference('BW'),
                'status' => $directorAuthored ? 'approved_pending_execution' : 'pending_director_approval',
                'requested_amount' => $amount,
                'approved_amount' => $directorAuthored ? $amount : null,
                'reason' => $reason,
                'requested_by' => $user->id,
                'approved_by' => $directorAuthored ? $user->id : null,
                'approved_at' => $directorAuthored ? now() : null,
                'idempotency_key' => $key,
            ]);
            $center = Center::query()->findOrFail($centerId);
            if (! $directorAuthored) {
                $this->notifier->withdrawalApprovalRequired($center, (int) $request->id, $amount);
            }

            return $this->withdrawalRequestPayload($request);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function approveWithdrawal(User $user, BudgetWithdrawalRequest $request, array $payload): array
    {
        abort_unless($this->access->canApprove($user), 403);
        $this->access->assertCenter($user, (int) $request->center_id);
        $action = (string) ($payload['action'] ?? 'approve');
        $remarks = $this->nullable($payload['remarks'] ?? $payload['reason'] ?? null);

        return DB::transaction(function () use ($user, $request, $action, $remarks, $payload): array {
            $request = BudgetWithdrawalRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'pending_director_approval') {
                throw ValidationException::withMessages(['status' => 'This withdrawal is not awaiting Director approval.']);
            }
            if ($action === 'reject') {
                if ($remarks === null || $remarks === '') {
                    throw ValidationException::withMessages(['remarks' => 'A rejection reason is required.']);
                }
                $request->update(['status' => 'rejected', 'director_remarks' => $remarks, 'approved_by' => $user->id]);

                return $this->withdrawalRequestPayload($request);
            }
            $approved = $this->money($payload['approved_amount'] ?? $request->requested_amount, 'approved_amount');
            $request->update([
                'status' => 'approved_pending_execution',
                'approved_amount' => $approved,
                'director_remarks' => $remarks,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);

            return $this->withdrawalRequestPayload($request);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function executeWithdrawal(User $user, array $payload): array
    {
        abort_unless($this->access->canExecuteWithdrawal($user), 403);
        $requestId = (int) ($payload['budget_withdrawal_request_id'] ?? $payload['request_id'] ?? 0);
        $amount = $this->money($payload['amount'] ?? null, 'amount');
        $date = $this->date($payload['withdrawn_on'] ?? $payload['withdrawal_date'] ?? $payload['return_date'] ?? null, 'withdrawn_on');
        $paymentMode = $this->paymentMode($payload['payment_mode'] ?? null);
        $utr = BudgetPaymentReference::resolve($payload + ['payment_mode' => $paymentMode]);
        $remarks = $this->nullable($payload['remarks'] ?? $payload['reason'] ?? null);
        $key = $this->nullable($payload['idempotency_key'] ?? null);

        return DB::transaction(function () use ($user, $requestId, $amount, $date, $utr, $paymentMode, $remarks, $key, $payload): array {
            if ($key !== null) {
                $existing = CenterBudgetWithdrawal::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof CenterBudgetWithdrawal) {
                    return $this->withdrawalPayload($existing);
                }
            }
            $request = BudgetWithdrawalRequest::query()->whereKey($requestId)->lockForUpdate()->firstOrFail();
            $this->access->assertCenter($user, (int) $request->center_id);
            if ($request->status !== 'approved_pending_execution') {
                throw ValidationException::withMessages(['request_id' => 'Finance can execute only an approved withdrawal.']);
            }
            if (Money::compare($amount, $request->approved_amount) > 0) {
                throw ValidationException::withMessages(['amount' => 'Withdrawal cannot exceed the approved amount.']);
            }

            return $this->postReturn($user, $request, $amount, $date, $paymentMode, $utr, $remarks, $key, $this->selectedReturnFund($payload));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function returnFund(User $user, array $payload): array
    {
        abort_unless($this->access->canExecuteWithdrawal($user), 403);
        $centerId = $this->resolveCenterId($user, $payload['center_id'] ?? null);
        $this->access->assertCenter($user, $centerId);
        $amount = $this->money($payload['amount'] ?? null, 'amount');
        $date = $this->date($payload['withdrawn_on'] ?? $payload['withdrawal_date'] ?? $payload['return_date'] ?? null, 'withdrawn_on');
        $paymentMode = $this->paymentMode($payload['payment_mode'] ?? null);
        $utr = BudgetPaymentReference::resolve($payload + ['payment_mode' => $paymentMode]);
        $remarks = $this->nullable($payload['remarks'] ?? $payload['reason'] ?? null);
        $key = $this->nullable($payload['idempotency_key'] ?? null);
        $selectedFund = $this->selectedReturnFund($payload);

        return DB::transaction(function () use ($user, $centerId, $amount, $date, $paymentMode, $utr, $remarks, $key, $selectedFund): array {
            if ($key !== null) {
                $existing = CenterBudgetWithdrawal::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof CenterBudgetWithdrawal) {
                    return $this->withdrawalPayload($existing);
                }
            }
            $request = BudgetWithdrawalRequest::query()->create([
                'center_id' => $centerId,
                'reference' => $this->nextReference('BW'),
                'status' => 'approved_pending_execution',
                'requested_amount' => $amount,
                'approved_amount' => $amount,
                'reason' => $remarks ?: 'Fund return',
                'requested_by' => $user->id,
                'approved_by' => $user->id,
                'approved_at' => now(),
                'idempotency_key' => $key !== null ? 'req-'.$key : null,
            ]);

            return $this->postReturn($user, $request, $amount, $date, $paymentMode, $utr, $remarks, $key, $selectedFund);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function previewReturn(User $user, int $centerId, string $amount, ?string $date = null, mixed $selectedFund = null): array
    {
        $this->access->assertCenter($user, $centerId);
        $amount = $this->money($amount, 'amount');
        $returnDate = $this->calculator->businessDate($date);
        $this->assertReturnDateOpen($centerId, $returnDate);
        $fund = $this->selectedReturnFund(['fund_id' => $selectedFund, 'center_fund_credit_id' => $selectedFund]);
        $allocation = $this->allocateReturn($centerId, $amount, $returnDate, $fund);
        $principalAfter = Money::sub($allocation['principal_before'], $allocation['principal_return']);
        if (Money::compare($principalAfter, '0.00') < 0) {
            $principalAfter = '0.00';
        }
        $interestAfter = Money::sub($allocation['interest_before'], $allocation['interest_payment']);
        if (Money::compare($interestAfter, '0.00') < 0) {
            $interestAfter = '0.00';
        }
        $selectedAfter = Money::sub($allocation['selected_principal_before'], $allocation['principal_return']);
        if (Money::compare($selectedAfter, '0.00') < 0) {
            $selectedAfter = '0.00';
        }

        return [
            'return_date' => $returnDate,
            'total_return_amount' => $amount,
            'selected_fund' => $allocation['selected_fund'],
            'eligible_funds' => $this->eligibleReturnFunds($centerId, $returnDate),
            'interest_payment' => $allocation['interest_payment'],
            'interest_payment_all_funds' => $allocation['interest_payment'],
            'principal_return' => $allocation['principal_return'],
            'principal_return_selected_fund' => $allocation['principal_return'],
            'selected_fund_balance' => $selectedAfter,
            'available_budget_before' => $allocation['available_before'],
            'available_budget_after' => Money::sub($allocation['available_before'], $amount),
            'principal_outstanding_before' => $allocation['principal_before'],
            'principal_outstanding_after' => $principalAfter,
            'total_principal_outstanding' => $principalAfter,
            'interest_outstanding_before' => $allocation['interest_before'],
            'interest_outstanding_after' => $interestAfter,
            'interest_outstanding' => $interestAfter,
            'balance_outstanding_before' => Money::add($allocation['principal_before'], $allocation['interest_before']),
            'balance_outstanding_after' => Money::add($principalAfter, $interestAfter),
            'balance_outstanding' => Money::add($principalAfter, $interestAfter),
            'monthly_interest_after' => $this->calculator->monthlyInterest($principalAfter),
            'new_monthly_interest_amount' => $this->calculator->monthlyInterest($principalAfter),
            'interest_allocations' => $allocation['interest_allocations'],
            'cutoff_date' => $allocation['cutoff_date'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function eligibleReturnFunds(int $centerId, ?string $date = null): array
    {
        $asOf = $this->calculator->businessDate($date);
        $rate = $this->calculator->rateOn($asOf);
        $rows = [];
        foreach ($this->calculator->fundWiseDetails($centerId, $asOf) as $lot) {
            if (! Money::isPositive($lot['principal_outstanding'] ?? '0.00') && ! Money::isPositive($lot['interest_outstanding'] ?? '0.00')) {
                continue;
            }
            $rows[] = [
                'fund_id' => (string) $lot['lot_id'],
                'reference' => $lot['reference'],
                'original_credit_date' => $lot['original_credit_date'],
                'original_amount' => $lot['original_amount'],
                'remaining_principal' => $lot['principal_outstanding'],
                'interest_rate' => $rate,
                'label' => ($lot['original_credit_date'] ?? '').' · '.$lot['reference'].' · Original ₹'.$lot['original_amount'].' · Remaining ₹'.$lot['principal_outstanding'].' · '.$rate.'%',
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function requests(User $user, ?int $centerId = null): array
    {
        $this->access->assertView($user);
        $ids = $centerId !== null ? [$centerId] : $this->access->centerIds($user);
        if ($centerId !== null) {
            $this->access->assertCenter($user, $centerId);
        }

        return FundRaiseRequest::query()
            ->with(['center', 'events.actor', 'requester'])
            ->whereIn('center_id', $ids === [] ? [-1] : $ids)
            ->orderByDesc('id')
            ->get()
            ->map(fn (FundRaiseRequest $request): array => $this->requestPayload($request))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function requestDetail(User $user, FundRaiseRequest $request): array
    {
        $this->access->assertCenter($user, (int) $request->center_id);

        return $this->requestPayload($request->load(['center', 'events.actor', 'directorApprovals', 'credits']));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function withdrawalRequests(User $user, ?int $centerId = null): array
    {
        $this->access->assertView($user);
        $ids = $centerId !== null ? [$centerId] : $this->access->centerIds($user);
        if ($centerId !== null) {
            $this->access->assertCenter($user, $centerId);
        }

        return BudgetWithdrawalRequest::query()
            ->whereIn('center_id', $ids === [] ? [-1] : $ids)
            ->orderByDesc('id')
            ->get()
            ->map(fn (BudgetWithdrawalRequest $request): array => $this->withdrawalRequestPayload($request))
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function credits(User $user, ?int $centerId = null): array
    {
        $this->access->assertView($user);
        $ids = $centerId !== null ? [$centerId] : $this->access->centerIds($user);

        return CenterFundCredit::query()
            ->whereIn('center_id', $ids === [] ? [-1] : $ids)
            ->orderByDesc('credited_on')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CenterFundCredit $credit): array => $this->creditPayload($this->loadCreditRelations($credit)))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function creditDetail(User $user, CenterFundCredit $credit): array
    {
        $this->access->assertCenter($user, (int) $credit->center_id);

        return $this->creditPayload($this->loadCreditRelations($credit));
    }

    /**
     * @return array<string, mixed>
     */
    public function returnDetail(User $user, CenterBudgetWithdrawal $withdrawal): array
    {
        $this->access->assertCenter($user, (int) $withdrawal->center_id);
        $withdrawal->loadMissing(['executedBy', 'center', 'selectedCredit', 'repayments']);

        return $this->withdrawalPayload($withdrawal) + [
            'center_name' => $withdrawal->center?->name,
            'returned_by' => $withdrawal->executedBy?->name,
            'system_entry_date' => $withdrawal->created_at?->timezone('Asia/Kolkata')->toDateTimeString(),
            'remarks' => $withdrawal->remarks,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function acknowledgeFundReturn(User $user, CenterBudgetWithdrawal $withdrawal, array $payload): array
    {
        abort_unless($this->access->canAcknowledgeFundReturn($user), 403);
        $this->access->assertCenter($user, (int) $withdrawal->center_id);
        abort_unless(\Illuminate\Support\Facades\Schema::hasTable('center_budget_withdrawal_acknowledgements'), 422, 'Fund return acknowledgement is not available until the acknowledgement migration is applied.');
        $response = strtolower(trim((string) ($payload['response'] ?? $payload['action'] ?? '')));
        if (! in_array($response, ['agree', 'agreed', 'disagree', 'disagreed'], true)) {
            throw ValidationException::withMessages(['response' => 'Choose Agree or Disagree.']);
        }
        $agreed = in_array($response, ['agree', 'agreed'], true);
        $reason = $this->nullable($payload['reason'] ?? $payload['remarks'] ?? null);
        if (! $agreed && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages(['reason' => 'Enter a disagreement reason.']);
        }
        $role = $user->isDirector() ? 'director' : 'center_coordinator';

        return DB::transaction(function () use ($user, $withdrawal, $agreed, $reason, $role): array {
            $withdrawal = CenterBudgetWithdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
            $existing = CenterBudgetWithdrawalAcknowledgement::query()
                ->where('center_budget_withdrawal_id', $withdrawal->id)
                ->where('responder_role', $role)
                ->lockForUpdate()
                ->first();
            if ($existing instanceof CenterBudgetWithdrawalAcknowledgement) {
                throw ValidationException::withMessages(['response' => 'This role has already submitted an acknowledgement for this fund return.']);
            }
            CenterBudgetWithdrawalAcknowledgement::query()->create([
                'center_id' => $withdrawal->center_id,
                'center_budget_withdrawal_id' => $withdrawal->id,
                'responder_user_id' => $user->id,
                'responder_name' => $user->name,
                'responder_role' => $role,
                'response' => $agreed ? 'agreed' : 'disagreed',
                'reason' => $agreed ? null : $reason,
                'responded_at' => now(),
            ]);
            if (! $agreed) {
                $center = Center::query()->findOrFail($withdrawal->center_id);
                $this->notifier->fundReturnDisputed($center, $withdrawal->fresh(['center']), $user, (string) $reason);
            }

            return $this->returnDetail($user, $withdrawal->fresh(['executedBy', 'center', 'selectedCredit', 'repayments']));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function acknowledgeFundCredit(User $user, CenterFundCredit $credit, array $payload): array
    {
        abort_unless($this->access->canAcknowledgeFundCredit($user), 403);
        $this->access->assertCenter($user, (int) $credit->center_id);
        abort_unless(\Illuminate\Support\Facades\Schema::hasTable('center_fund_credit_acknowledgements'), 422, 'Fund credit acknowledgement is not available until the acknowledgement migration is applied.');
        $response = strtolower(trim((string) ($payload['response'] ?? $payload['action'] ?? '')));
        if (! in_array($response, ['agree', 'agreed', 'disagree', 'disagreed'], true)) {
            throw ValidationException::withMessages(['response' => 'Choose Agree or Disagree.']);
        }
        $agreed = in_array($response, ['agree', 'agreed'], true);
        $reason = $this->nullable($payload['reason'] ?? $payload['remarks'] ?? null);
        if (! $agreed && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages(['reason' => 'Enter a disagreement reason.']);
        }
        $role = $user->isDirector() ? 'director' : 'center_coordinator';

        return DB::transaction(function () use ($user, $credit, $agreed, $reason, $role): array {
            $credit = CenterFundCredit::query()->whereKey($credit->id)->lockForUpdate()->firstOrFail();
            $existing = CenterFundCreditAcknowledgement::query()
                ->where('center_fund_credit_id', $credit->id)
                ->where('responder_role', $role)
                ->lockForUpdate()
                ->first();
            if ($existing instanceof CenterFundCreditAcknowledgement) {
                throw ValidationException::withMessages(['response' => 'This role has already submitted an acknowledgement for this fund credit.']);
            }
            CenterFundCreditAcknowledgement::query()->create([
                'center_id' => $credit->center_id,
                'center_fund_credit_id' => $credit->id,
                'responder_user_id' => $user->id,
                'responder_name' => $user->name,
                'responder_role' => $role,
                'response' => $agreed ? 'agreed' : 'disagreed',
                'reason' => $agreed ? null : $reason,
                'responded_at' => now(),
            ]);
            if (! $agreed) {
                $center = Center::query()->findOrFail($credit->center_id);
                $this->notifier->fundCreditDisputed($center, $credit->fresh(['creditedBy', 'center']), $user, (string) $reason);
            }

            return $this->creditPayload($this->loadCreditRelations($credit->fresh()));
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function ledger(User $user, int $centerId, ?string $from = null, ?string $to = null, ?string $type = null, ?string $reference = null, ?string $reviewStatus = null): array
    {
        $this->access->assertCenter($user, $centerId);
        $reservations = \App\Models\CenterBudgetReservation::query()
            ->with('claim')
            ->where('center_id', $centerId)
            ->where('status', 'active')
            ->get()
            ->map(fn ($row): array => [
                'expense_claim_id' => $row->expense_claim_id,
                'claim_number' => $row->claim?->claim_number,
                'amount' => $row->amount,
                'reserved_at' => $row->reserved_at?->toDateTimeString(),
            ])
            ->all();
        $entries = $this->enrichLedgerReview($this->ledger->reconciledBudgetRows($centerId, $from, $to, $type, $reference));
        $status = strtolower(trim((string) $reviewStatus));
        if (in_array($status, ['pending_review', 'acknowledged', 'disputed'], true)) {
            $entries = array_values(array_filter(
                $entries,
                fn (array $row): bool => in_array($row['transaction_type'] ?? '', ['company_fund_credit', 'interest_payment', 'principal_return', 'withdrawal_to_company'], true)
                    && ($row['review_status'] ?? '') === $status,
            ));
        }

        return [
            'entries' => $entries,
            'reservations' => $reservations,
            'summary' => $this->calculator->snapshot($centerId, $to),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function unifiedLedger(User $user, int $centerId, array $filters = []): array
    {
        $this->access->assertCenter($user, $centerId);
        $entries = $this->enrichLedgerReview($this->ledger->reconciledBudgetRows($centerId));

        return $this->unifiedLedger->build($centerId, $entries, $filters);
    }

    /**
     * @return array<string, mixed>
     */
    public function fundLedgerDetail(User $user, int $centerId, string $fundId): array
    {
        $this->access->assertCenter($user, $centerId);
        $lots = [];
        foreach ($this->calculator->fundWiseDetails($centerId) as $lot) {
            $lots[(string) $lot['lot_id']] = $lot;
        }
        $lot = $lots[$fundId] ?? null;
        if ($lot === null) {
            throw ValidationException::withMessages(['fund_id' => 'The selected fund could not be found.']);
        }
        $credit = $fundId === 'opening' ? null : CenterFundCredit::query()->find((int) $fundId);
        $principalHistory = [];
        foreach ($this->activeRepayments($centerId)->orderBy('repaid_on')->orderBy('id')->get() as $repayment) {
            $match = $fundId === 'opening'
                ? (bool) $repayment->opening_principal
                : (int) $repayment->center_fund_credit_id === (int) $fundId;
            if (! $match) {
                continue;
            }
            $withdrawal = CenterBudgetWithdrawal::query()->find($repayment->center_budget_withdrawal_id);
            $principalHistory[] = [
                'date' => $repayment->repaid_on?->toDateString(),
                'amount' => Money::decimal($repayment->amount),
                'transaction_reference' => $withdrawal?->reference,
                'fund_reference' => $lot['fund_reference'] ?? $lot['reference'],
            ];
        }
        $interestHistory = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('center_interest_payment_allocations')) {
            foreach (CenterInterestPaymentAllocation::query()
                ->where('center_id', $centerId)
                ->when(
                    $fundId === 'opening',
                    fn ($query) => $query->where('opening_principal', true),
                    fn ($query) => $query->where('center_fund_credit_id', (int) $fundId),
                )
                ->orderBy('allocated_on')
                ->orderBy('id')
                ->get() as $allocation) {
                $withdrawal = $allocation->center_budget_withdrawal_id
                    ? CenterBudgetWithdrawal::query()->find($allocation->center_budget_withdrawal_id)
                    : null;
                $interestHistory[] = [
                    'date' => $allocation->allocated_on?->toDateString(),
                    'amount' => Money::decimal($allocation->amount),
                    'transaction_reference' => $withdrawal?->reference,
                    'fund_reference' => $lot['fund_reference'] ?? $lot['reference'],
                ];
            }
        }
        $acknowledgement = $credit instanceof CenterFundCredit
            ? $this->reviewSummary($this->loadCreditRelations($credit))
            : [];
        $snapshot = $this->calculator->snapshot($centerId);

        return [
            'fund_id' => $fundId,
            'fund_reference' => $lot['fund_reference'] ?? $lot['reference'],
            'original_credit_date' => $lot['original_credit_date'],
            'original_amount' => $lot['original_amount'],
            'principal_returned' => $lot['principal_returned'],
            'principal_outstanding' => $lot['principal_outstanding'],
            'monthly_rate' => $snapshot['monthly_rate'] ?? $this->calculator->monthlyRate(),
            'monthly_interest' => $lot['monthly_interest'] ?? $this->calculator->monthlyInterest((string) $lot['principal_outstanding']),
            'interest_accrued' => $lot['interest_accrued'],
            'interest_paid' => $lot['interest_paid'],
            'interest_outstanding' => $lot['interest_outstanding'],
            'balance_outstanding' => Money::add($lot['principal_outstanding'], $lot['interest_outstanding']),
            'fund_status' => $lot['fund_status'] ?? $lot['status'],
            'duration' => $lot['duration'] ?? '0M 0D',
            'transaction_reference' => $lot['transaction_reference'] ?? ($credit?->reference),
            'periods' => $lot['periods'] ?? [],
            'principal_history' => $principalHistory,
            'interest_history' => $interestHistory,
            'acknowledgement' => $acknowledgement,
            'credit_id' => $credit?->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function interestReturnBreakdown(User $user, int $returnId): array
    {
        $withdrawal = CenterBudgetWithdrawal::query()->findOrFail($returnId);
        $this->access->assertCenter($user, (int) $withdrawal->center_id);
        $rows = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('center_interest_payment_allocations')) {
            foreach (CenterInterestPaymentAllocation::query()
                ->where('center_budget_withdrawal_id', $withdrawal->id)
                ->orderBy('id')
                ->get() as $allocation) {
                $credit = $allocation->center_fund_credit_id
                    ? CenterFundCredit::query()->find($allocation->center_fund_credit_id)
                    : null;
                $rows[] = [
                    'fund_id' => $allocation->opening_principal ? 'opening' : (string) $allocation->center_fund_credit_id,
                    'fund_reference' => $allocation->opening_principal
                        ? 'OPENING'
                        : \App\Support\CenterFundReference::display($credit?->fund_reference, $credit?->reference),
                    'amount' => Money::decimal($allocation->amount),
                    'allocated_on' => $allocation->allocated_on?->toDateString(),
                ];
            }
        }

        return [
            'return_id' => $withdrawal->id,
            'transaction_reference' => $withdrawal->reference,
            'amount' => Money::decimal($withdrawal->interest_paid ?? '0.00'),
            'allocations' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function interestStatement(User $user, int $centerId, ?string $asOf = null, ?string $from = null): array
    {
        $this->access->assertCenter($user, $centerId);
        $today = $this->calculator->businessDate(null);
        $to = $this->calculator->businessDate($asOf);
        if ($to > $today) {
            $to = $today;
        }
        $fromDate = $from !== null && trim($from) !== '' ? $this->calculator->businessDate($from) : null;
        $snapshot = $this->calculator->snapshot($centerId, $to);
        $openingDate = $fromDate ? $this->calculator->businessDate(\Illuminate\Support\Carbon::parse($fromDate)->subDay()->toDateString()) : null;
        $opening = $openingDate ? $this->calculator->snapshot($centerId, $openingDate) : [
            'outstanding_company_principal' => $snapshot['opening_principal'],
            'total_accrued_interest' => $snapshot['opening_accrued_interest'],
        ];
        $credits = CenterFundCredit::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->when($fromDate, fn ($query) => $query->whereDate('credited_on', '>=', $fromDate))
            ->whereDate('credited_on', '<=', $to)
            ->sum('amount');
        $repayments = $this->activeRepayments($centerId)
            ->when($fromDate, fn ($query) => $query->whereDate('repaid_on', '>=', $fromDate))
            ->whereDate('repaid_on', '<=', $to)
            ->sum('amount');
        $periodInterest = Money::sub($snapshot['total_accrued_interest'], $opening['total_accrued_interest'] ?? '0.00');
        if (Money::compare($periodInterest, '0.00') < 0) {
            $periodInterest = '0.00';
        }

        return [
            'summary' => $snapshot,
            'statement' => [
                'opening_principal' => $opening['outstanding_company_principal'] ?? '0.00',
                'fund_credits' => Money::decimal($credits),
                'principal_repayments' => Money::decimal($repayments),
                'closing_principal' => $snapshot['outstanding_company_principal'],
                'interest_rate' => $snapshot['monthly_rate'],
                'interest_period_from' => $fromDate,
                'interest_period_to' => $to,
                'interest_accrued' => $periodInterest,
                'total_accrued_interest' => $snapshot['total_accrued_interest'],
                'interest_paid' => $snapshot['interest_settled'],
                'outstanding_interest' => $snapshot['outstanding_accrued_interest'],
            ],
            'principal_ledger' => $this->ledger->reconciledPrincipalRows($centerId, $fromDate, $to),
            'lots' => $this->calculator->fundWiseDetails($centerId, $to),
            'history' => $this->calculator->interestHistory($centerId, $fromDate, $to),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function incomes(User $user, ?int $centerId = null): array
    {
        $this->access->assertView($user);
        $ids = $centerId !== null ? [$centerId] : $this->access->centerIds($user);
        if ($centerId !== null) {
            $this->access->assertCenter($user, $centerId);
        }

        return CenterIncome::query()
            ->whereIn('center_id', $ids === [] ? [-1] : $ids)
            ->orderByDesc('income_date')
            ->orderByDesc('id')
            ->get()
            ->map(function (CenterIncome $income): array {
                $row = $income->toApiArray();
                $row['payment_mode'] = $income->payment_mode;
                $row['reference_display'] = BudgetPaymentReference::display($income->reference, $income->payment_mode);

                return $row;
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function directAuthorizations(User $user, ?int $centerId = null): array
    {
        $this->access->assertView($user);
        $ids = $centerId !== null ? [$centerId] : $this->access->centerIds($user);
        if ($centerId !== null) {
            $this->access->assertCenter($user, $centerId);
        }

        return CenterDirectFundAuthorization::query()
            ->with(['center', 'authorizer'])
            ->whereIn('center_id', $ids === [] ? [-1] : $ids)
            ->orderByDesc('id')
            ->get()
            ->map(fn (CenterDirectFundAuthorization $row): array => $this->authorizationPayload($row))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function recordInterestSettlement(User $user, array $payload): array
    {
        abort_unless($this->access->canCredit($user), 403);
        $centerId = $this->resolveCenterId($user, $payload['center_id'] ?? null);
        $this->access->assertCenter($user, $centerId);
        $amount = $this->money($payload['amount'] ?? null, 'amount');
        $date = $this->date($payload['settled_on'] ?? null, 'settled_on');

        $snapshot = $this->calculator->snapshot($centerId, $date);
        if (Money::compare($amount, $snapshot['outstanding_accrued_interest']) > 0) {
            throw ValidationException::withMessages(['amount' => 'Interest payment cannot exceed outstanding interest.']);
        }
        $row = CenterInterestSettlement::query()->create([
            'center_id' => $centerId,
            'reference' => $this->nextReference('IS'),
            'amount' => $amount,
            'settled_on' => $date,
            'utr' => $this->nullable($payload['utr'] ?? null),
            'remarks' => $this->nullable($payload['remarks'] ?? null),
            'recorded_by' => $user->id,
        ]);
        $this->ledger->postBudget(
            $centerId,
            $date,
            'interest_payment',
            $row->reference,
            'Interest payment '.$row->reference,
            $amount,
            '0.00',
            CenterInterestSettlement::class,
            (int) $row->id,
            'interest:'.$row->id,
            $user,
        );

        return [
            'id' => $row->id,
            'reference' => $row->reference,
            'amount' => $row->amount,
            'settled_on' => $row->settled_on?->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function paidExpenseDetail(User $user, int $centerId, ?string $from = null, ?string $to = null): array
    {
        $this->access->assertCenter($user, $centerId);
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        $openingDate = $budget instanceof CenterBudget && $budget->isActive() ? $budget->opening_as_of?->toDateString() : null;
        $rows = $this->calculator->paidExpenseMovements($centerId, $to, $openingDate);
        if ($from !== null && $from !== '') {
            $rows = array_values(array_filter($rows, fn (array $row): bool => ($row['date'] ?? '') >= $from));
        }
        $asset = '0.00';
        $operating = '0.00';
        $total = '0.00';
        foreach ($rows as $row) {
            $total = Money::add($total, $row['amount']);
            if (($row['classification'] ?? '') === 'asset') {
                $asset = Money::add($asset, $row['amount']);
            } else {
                $operating = Money::add($operating, $row['amount']);
            }
        }

        return [
            'total_paid_expenses' => $total,
            'asset_expenses' => $asset,
            'operating_expenses' => $operating,
            'entries' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function saveOpeningBalance(User $user, array $payload): array
    {
        abort_unless($this->access->canVerifyOpening($user), 403);
        $centerId = (int) ($payload['center_id'] ?? 0);
        $this->access->assertCenter($user, $centerId);
        $budget = $this->ensureBudgetRow($centerId);
        if ($budget->activated_at !== null) {
            throw ValidationException::withMessages(['center_id' => 'Activated opening balances cannot be edited.']);
        }
        $budget->update([
            'opening_available_budget' => $this->money($payload['opening_available_budget'] ?? '0', 'opening_available_budget', true),
            'opening_principal' => $this->money($payload['opening_principal'] ?? '0', 'opening_principal', true),
            'opening_accrued_interest' => $this->money($payload['opening_accrued_interest'] ?? '0', 'opening_accrued_interest', true),
            'opening_as_of' => $this->date($payload['opening_as_of'] ?? AttendanceCalendar::today()->toDateString(), 'opening_as_of'),
            'opening_status' => 'unverified',
        ]);

        return $budget->fresh()->toArray();
    }

    public function verifyOpeningBalance(User $user, int $centerId): array
    {
        abort_unless($this->access->canVerifyOpening($user), 403);
        $this->access->assertCenter($user, $centerId);
        $budget = $this->ensureBudgetRow($centerId);
        $budget->update([
            'opening_status' => 'verified',
            'opening_verified_at' => now(),
            'opening_verified_by' => $user->id,
        ]);

        return $budget->fresh()->toArray();
    }

    public function activateCenter(User $user, int $centerId, string $note): array
    {
        abort_unless($user->isAdmin(), 403);
        $this->access->assertCenter($user, $centerId);
        $budget = $this->ensureBudgetRow($centerId);
        if ($budget->opening_status !== 'verified') {
            throw ValidationException::withMessages(['center_id' => 'Verify the opening balance before activation.']);
        }
        $budget->update([
            'activated_at' => now(),
            'activated_by' => $user->id,
            'activation_note' => $note,
        ]);
        if (Money::isPositive($budget->opening_available_budget) || Money::compare($budget->opening_available_budget, '0.00') === 0) {
            $this->ledger->postBudget(
                $centerId,
                $budget->opening_as_of?->toDateString() ?? $this->calculator->businessDate(),
                'opening_balance',
                'OB-'.$centerId,
                'Approved opening balance',
                '0.00',
                Money::decimal($budget->opening_available_budget),
                CenterBudget::class,
                (int) $budget->id,
                'opening:'.$centerId,
                $user,
            );
        }
        if (Money::isPositive($budget->opening_principal)) {
            $this->ledger->postPrincipal(
                $centerId,
                $budget->opening_as_of?->toDateString() ?? $this->calculator->businessDate(),
                'opening_principal',
                'OB-'.$centerId,
                Money::decimal($budget->opening_principal),
                '0.00',
                CenterBudget::class,
                (int) $budget->id,
            );
        }

        return $budget->fresh()->toArray();
    }

    public function enableEnforcement(User $user, bool $enabled): array
    {
        abort_unless($user->isAdmin(), 403);
        $settings = CenterBudgetSetting::current();
        $settings->update([
            'budget_enforcement_enabled' => $enabled,
            'updated_by' => $user->id,
        ]);

        return $settings->fresh()->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function reconciliation(User $user, ?int $centerId = null): array
    {
        abort_unless($user->isAdmin() || $user->isDirector() || $user->isFinanceTeam(), 403);
        $ids = $centerId !== null ? [$centerId] : $this->access->centerIds($user);
        $rows = [];
        foreach ($ids as $id) {
            $paid = ExpenseClaim::query()
                ->where('center_id', $id)
                ->whereIn('payment_status', ['paid', 'settled_via_wallet'])
                ->count();
            $pending = ExpenseClaim::query()
                ->where('center_id', $id)
                ->whereNotIn('status', ['draft', 'rejected'])
                ->where('payment_status', 'unpaid')
                ->count();
            $budget = CenterBudget::query()->where('center_id', $id)->first();
            $rows[] = [
                'center_id' => $id,
                'center_name' => Center::query()->whereKey($id)->value('name'),
                'paid_expenses' => $paid,
                'pending_expenses' => $pending,
                'wallet_balance' => \App\Models\CenterWallet::query()->where('center_id', $id)->value('balance'),
                'income_received' => CenterIncome::query()->where('center_id', $id)->where('status', CenterIncomeStatus::Verified)->sum('amount'),
                'opening_status' => $budget?->opening_status ?? 'unverified',
                'activated' => $budget?->isActive() ?? false,
                'note' => 'Historical expenses are not treated as company fund credits. Opening balances remain unverified until authorized.',
            ];
        }

        return [
            'cutover_date' => $this->calculator->cutoverDate(),
            'enforcement_enabled' => CenterBudgetSetting::current()->budget_enforcement_enabled,
            'centers' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function requestReversal(User $user, array $payload): array
    {
        abort_unless($this->access->canExecuteReversal($user) || $this->access->canAuthorizeReversal($user), 403);
        $centerId = (int) ($payload['center_id'] ?? 0);
        $this->access->assertCenter($user, $centerId);
        $reason = trim((string) ($payload['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Enter the reversal reason.']);
        }
        $row = CenterBudgetReversal::query()->create([
            'center_id' => $centerId,
            'reference' => $this->nextReference('RV'),
            'source_type' => (string) ($payload['source_type'] ?? ''),
            'source_id' => (int) ($payload['source_id'] ?? 0),
            'status' => 'requested',
            'reason' => $reason,
            'requested_by' => $user->id,
        ]);

        return $row->toArray();
    }

    public function authorizeReversal(User $user, CenterBudgetReversal $reversal): array
    {
        abort_unless($this->access->canAuthorizeReversal($user), 403);
        $this->access->assertCenter($user, (int) $reversal->center_id);
        $reversal->update([
            'status' => 'authorized',
            'authorized_by' => $user->id,
            'authorized_at' => now(),
        ]);

        return $reversal->fresh()->toArray();
    }

    public function executeReversal(User $user, CenterBudgetReversal $reversal): array
    {
        abort_unless($this->access->canExecuteReversal($user), 403);
        $this->access->assertCenter($user, (int) $reversal->center_id);

        return DB::transaction(function () use ($user, $reversal): array {
            $reversal = CenterBudgetReversal::query()->whereKey($reversal->id)->lockForUpdate()->firstOrFail();
            if ($reversal->status !== 'authorized') {
                throw ValidationException::withMessages(['status' => 'A Director must authorize the reversal before Finance can execute it.']);
            }
            CenterBudget::query()->where('center_id', $reversal->center_id)->lockForUpdate()->first();
            if ($reversal->source_type === CenterFundCredit::class || $reversal->source_type === 'fund_credit') {
                $credit = CenterFundCredit::query()->whereKey($reversal->source_id)->lockForUpdate()->firstOrFail();
                if ($credit->reversed_at !== null) {
                    throw ValidationException::withMessages(['source_id' => 'This fund credit has already been reversed.']);
                }
                if (Money::compare($credit->remaining_principal, $credit->amount) !== 0) {
                    throw ValidationException::withMessages(['source_id' => 'A partially repaid fund credit cannot be reversed.']);
                }
                $credit->update(['reversed_at' => now(), 'remaining_principal' => '0.00']);
                $request = FundRaiseRequest::query()->whereKey($credit->fund_raise_request_id)->lockForUpdate()->first();
                if ($request instanceof FundRaiseRequest) {
                    $credited = Money::sub($request->credited_amount, $credit->amount);
                    $request->update([
                        'credited_amount' => $credited,
                        'status' => Money::isPositive($credited) ? 'partially_credited' : 'approved_pending_budget_credit',
                    ]);
                }
                $this->ledger->postBudget(
                    (int) $credit->center_id,
                    $this->calculator->businessDate(),
                    'authorized_reversal',
                    $reversal->reference,
                    'Reversal of fund credit '.$credit->reference,
                    Money::decimal($credit->amount),
                    '0.00',
                    CenterBudgetReversal::class,
                    (int) $reversal->id,
                    'reversal:'.$reversal->id,
                    $user,
                );
                $this->ledger->postPrincipal(
                    (int) $credit->center_id,
                    $this->calculator->businessDate(),
                    'reversal',
                    $reversal->reference,
                    '0.00',
                    Money::decimal($credit->amount),
                    CenterBudgetReversal::class,
                    (int) $reversal->id,
                );
            } elseif ($reversal->source_type === CenterBudgetWithdrawal::class || $reversal->source_type === 'withdrawal') {
                $withdrawal = CenterBudgetWithdrawal::query()->whereKey($reversal->source_id)->lockForUpdate()->firstOrFail();
                if ($withdrawal->reversed_at !== null) {
                    throw ValidationException::withMessages(['source_id' => 'This withdrawal has already been reversed.']);
                }
                $withdrawal->update(['reversed_at' => now()]);
                if (\Illuminate\Support\Facades\Schema::hasColumn('center_interest_settlements', 'reversed_at')) {
                    CenterInterestSettlement::query()
                        ->where('center_budget_withdrawal_id', $withdrawal->id)
                        ->whereNull('reversed_at')
                        ->update(['reversed_at' => now()]);
                }
                foreach ($withdrawal->repayments as $repayment) {
                    if (\Illuminate\Support\Facades\Schema::hasColumn('center_principal_repayments', 'reversed_at') && $repayment->reversed_at !== null) {
                        continue;
                    }
                    if ($repayment->center_fund_credit_id) {
                        $lot = CenterFundCredit::query()->whereKey($repayment->center_fund_credit_id)->lockForUpdate()->first();
                        if ($lot instanceof CenterFundCredit) {
                            $lot->update(['remaining_principal' => Money::add($lot->remaining_principal, $repayment->amount)]);
                        }
                    }
                    if (\Illuminate\Support\Facades\Schema::hasColumn('center_principal_repayments', 'reversed_at')) {
                        $repayment->update(['reversed_at' => now()]);
                    } else {
                        $repayment->delete();
                    }
                }
                $this->ledger->postBudget(
                    (int) $withdrawal->center_id,
                    $this->calculator->businessDate(),
                    'authorized_reversal',
                    $reversal->reference,
                    'Reversal of withdrawal '.$withdrawal->reference,
                    '0.00',
                    Money::decimal($withdrawal->amount),
                    CenterBudgetReversal::class,
                    (int) $reversal->id,
                    'reversal:'.$reversal->id,
                    $user,
                );
                if (Money::isPositive($withdrawal->principal_repaid)) {
                    $this->ledger->postPrincipal(
                        (int) $withdrawal->center_id,
                        $this->calculator->businessDate(),
                        'reversal',
                        $reversal->reference,
                        Money::decimal($withdrawal->principal_repaid),
                        '0.00',
                        CenterBudgetReversal::class,
                        (int) $reversal->id,
                    );
                }
            } else {
                throw ValidationException::withMessages(['source_type' => 'This transaction type cannot be reversed.']);
            }
            $reversal->update([
                'status' => 'executed',
                'executed_by' => $user->id,
                'executed_at' => now(),
            ]);

            return $reversal->fresh()->toArray();
        });
    }

    public function postIncomeIfActive(CenterIncome $income, ?User $user = null): void
    {
        $budget = CenterBudget::query()->where('center_id', $income->center_id)->first();
        if (! $budget instanceof CenterBudget || ! $budget->isActive()) {
            return;
        }
        $this->ledger->postBudget(
            (int) $income->center_id,
            $income->income_date?->toDateString() ?? $this->calculator->businessDate(),
            'income_credit',
            (string) ($income->reference ?: 'INC-'.$income->id),
            'Income received: '.$income->category,
            '0.00',
            Money::decimal($income->amount),
            CenterIncome::class,
            (int) $income->id,
            'income:'.$income->id,
            $user,
        );
    }

    /**
     * @return array<string, bool>
     */
    public function actions(User $user): array
    {
        return [
            'request_fund' => $this->access->canRequestFunds($user),
            'initiate_fund_raise_request' => $this->access->canInitiateFundRaiseRequest($user),
            'review_fund_request' => $this->access->fundRequestWorkflowEnabled() && $this->access->canCoordinate($user),
            'approve_fund_request' => $this->access->fundRequestWorkflowEnabled() && $this->access->canApprove($user),
            'credit_approved_fund' => $this->access->canCredit($user),
            'authorize_direct_fund' => $this->access->fundRequestWorkflowEnabled() && $this->access->canAuthorizeDirectFund($user),
            'acknowledge_fund_credit' => $this->access->canAcknowledgeFundCredit($user),
            'acknowledge_fund_return' => $this->access->canAcknowledgeFundReturn($user),
            'add_income' => $this->access->canRecordIncome($user),
            'withdraw_budget' => $this->access->canRequestWithdrawal($user),
            'execute_withdrawal' => $this->access->canExecuteWithdrawal($user),
            'view_ledger' => $this->access->canView($user),
            'view_interest' => $this->access->canView($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function postReturn(
        User $user,
        BudgetWithdrawalRequest $request,
        string $amount,
        string $date,
        string $paymentMode,
        ?string $utr,
        ?string $remarks,
        ?string $key,
        array $selectedFund,
    ): array {
        $centerId = (int) $request->center_id;
        $this->ensureBudgetRow($centerId);
        CenterBudget::query()->where('center_id', $centerId)->lockForUpdate()->first();
        $this->assertReturnDateOpen($centerId, $date);
        if ($utr !== null && CenterBudgetWithdrawal::query()->where('center_id', $centerId)->where('utr', $utr)->whereNull('reversed_at')->exists()) {
            throw ValidationException::withMessages(['utr' => BudgetPaymentReference::duplicateMessage($paymentMode)]);
        }
        $preview = $this->previewReturn($user, $centerId, $amount, $date, $selectedFund['fund_id']);
        $allocation = $this->allocateReturn($centerId, $amount, $date, $selectedFund);
        $payload = [
            'center_id' => $centerId,
            'budget_withdrawal_request_id' => $request->id,
            'reference' => $this->nextReference('WD'),
            'amount' => $amount,
            'principal_repaid' => $allocation['principal_return'],
            'surplus_returned' => '0.00',
            'withdrawn_on' => $date,
            'payment_mode' => $paymentMode,
            'utr' => $utr,
            'remarks' => $remarks,
            'idempotency_key' => $key,
            'executed_by' => $user->id,
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('center_budget_withdrawals', 'center_fund_credit_id')) {
            $payload['center_fund_credit_id'] = $selectedFund['credit_id'];
            $payload['opening_principal'] = $selectedFund['opening'];
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('center_budget_withdrawals', 'interest_paid')) {
            $payload['interest_paid'] = $allocation['interest_payment'];
        }
        $withdrawal = CenterBudgetWithdrawal::query()->create($payload);
        $settlement = null;
        if (Money::isPositive($allocation['interest_payment'])) {
            $settlementPayload = [
                'center_id' => $centerId,
                'reference' => $this->nextReference('IS'),
                'amount' => $allocation['interest_payment'],
                'settled_on' => $date,
                'utr' => $utr,
                'remarks' => $remarks,
                'recorded_by' => $user->id,
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('center_interest_settlements', 'center_budget_withdrawal_id')) {
                $settlementPayload['center_budget_withdrawal_id'] = $withdrawal->id;
            }
            $settlement = CenterInterestSettlement::query()->create($settlementPayload);
            if (\Illuminate\Support\Facades\Schema::hasColumn('center_budget_withdrawals', 'interest_settlement_id')) {
                $withdrawal->update(['interest_settlement_id' => $settlement->id]);
            }
            $this->storeInterestAllocations($centerId, $settlement, $withdrawal, $allocation['interest_allocations'], $date);
            $this->ledger->postBudget(
                $centerId,
                $date,
                'interest_payment',
                $withdrawal->reference,
                'Interest payment '.$withdrawal->reference,
                $allocation['interest_payment'],
                '0.00',
                CenterBudgetWithdrawal::class,
                (int) $withdrawal->id,
                'return-interest:'.$withdrawal->id,
                $user,
            );
        }
        if (Money::isPositive($allocation['principal_return'])) {
            $this->allocateSelectedFund($centerId, $withdrawal, $allocation['principal_return'], $date, $selectedFund);
            $this->ledger->postBudget(
                $centerId,
                $date,
                'principal_return',
                $withdrawal->reference,
                'Principal return '.$withdrawal->reference,
                $allocation['principal_return'],
                '0.00',
                CenterBudgetWithdrawal::class,
                (int) $withdrawal->id,
                'return-principal:'.$withdrawal->id,
                $user,
            );
            $this->ledger->postPrincipal(
                $centerId,
                $date,
                'principal_repayment',
                $withdrawal->reference,
                '0.00',
                $allocation['principal_return'],
                CenterBudgetWithdrawal::class,
                (int) $withdrawal->id,
            );
        }
        $request->update(['status' => 'completed']);
        $center = Center::query()->findOrFail($centerId);
        $this->notifier->fundReturnPosted($center, $withdrawal->fresh(['executedBy', 'center', 'selectedCredit']), $user);

        return $this->withdrawalPayload($withdrawal->fresh(['repayments'])) + [
            'preview' => $preview,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function allocateReturn(int $centerId, string $amount, string $returnDate, array $selectedFund): array
    {
        $cutoff = \Illuminate\Support\Carbon::parse($returnDate)->subDay()->toDateString();
        $before = $this->calculator->snapshot($centerId, $cutoff);
        $current = $this->calculator->snapshot($centerId, $returnDate);
        $available = $current['actual_available_budget'] ?? $current['available_budget'];
        if (Money::compare($amount, $available) > 0) {
            throw ValidationException::withMessages(['amount' => 'Return cannot exceed the available fund.']);
        }
        $interestBefore = Money::sub($before['total_accrued_interest'], $current['interest_settled'] ?? $current['interest_paid'] ?? '0.00');
        if (Money::compare($interestBefore, '0.00') < 0) {
            $interestBefore = '0.00';
        }
        $principalBefore = $current['outstanding_company_principal'];
        $selected = $this->selectedFundBalance($centerId, $returnDate, $selectedFund);
        $maxReturn = Money::add($interestBefore, $selected['remaining_principal']);
        if (Money::compare($amount, $maxReturn) > 0) {
            throw ValidationException::withMessages(['amount' => 'Return cannot exceed outstanding interest across all funds plus the selected fund outstanding principal.']);
        }
        $interestPayment = Money::compare($amount, $interestBefore) > 0 ? $interestBefore : $amount;
        $principalReturn = Money::sub($amount, $interestPayment);
        if (Money::isPositive($principalReturn) && Money::compare($interestPayment, $interestBefore) < 0) {
            throw ValidationException::withMessages(['amount' => 'Principal cannot be returned while outstanding interest remains unpaid.']);
        }
        if (Money::compare($principalReturn, $selected['remaining_principal']) > 0) {
            throw ValidationException::withMessages(['amount' => 'Principal return cannot exceed the selected fund outstanding principal.']);
        }

        return [
            'cutoff_date' => $cutoff,
            'available_before' => $available,
            'interest_before' => $interestBefore,
            'principal_before' => $principalBefore,
            'selected_principal_before' => $selected['remaining_principal'],
            'selected_fund' => $selected,
            'interest_payment' => $interestPayment,
            'principal_return' => $principalReturn,
            'interest_allocations' => $this->allocateInterestOldestFirst($centerId, $cutoff, $returnDate, $interestPayment),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fifoPreview(int $centerId, string $principalReturn, string $date): array
    {
        $remaining = Money::decimal($principalReturn);
        $rows = [];
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        if ($budget instanceof CenterBudget && $budget->isActive() && Money::isPositive($budget->opening_principal) && Money::isPositive($remaining)) {
            $already = '0.00';
            foreach ($this->activeRepayments($centerId)->where('opening_principal', true)->get() as $row) {
                $already = Money::add($already, $row->amount);
            }
            $openRemaining = Money::sub($budget->opening_principal, $already);
            if (Money::isPositive($openRemaining)) {
                $take = Money::compare($remaining, $openRemaining) > 0 ? $openRemaining : $remaining;
                $rows[] = [
                    'reference' => 'OPENING',
                    'original_credit_date' => $budget->opening_as_of?->toDateString(),
                    'principal_return' => $take,
                    'principal_outstanding_after' => Money::sub($openRemaining, $take),
                ];
                $remaining = Money::sub($remaining, $take);
            }
        }
        $lots = CenterFundCredit::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->where('remaining_principal', '>', 0)
            ->whereDate('credited_on', '<=', $date)
            ->orderBy('credited_on')
            ->orderBy('id')
            ->get();
        foreach ($lots as $lot) {
            if (! Money::isPositive($remaining)) {
                break;
            }
            $take = Money::compare($remaining, $lot->remaining_principal) > 0
                ? Money::decimal($lot->remaining_principal)
                : $remaining;
            $rows[] = [
                'reference' => $lot->reference,
                'original_credit_date' => $lot->credited_on?->toDateString(),
                'original_amount' => $lot->amount,
                'principal_return' => $take,
                'principal_outstanding_after' => Money::sub($lot->remaining_principal, $take),
            ];
            $remaining = Money::sub($remaining, $take);
        }

        return $rows;
    }

    private function activeRepayments(int $centerId)
    {
        return CenterPrincipalRepayment::query()
            ->where('center_id', $centerId)
            ->when(
                \Illuminate\Support\Facades\Schema::hasColumn('center_principal_repayments', 'reversed_at'),
                fn ($query) => $query->whereNull('reversed_at'),
            );
    }

    private function assertReturnDateOpen(int $centerId, string $date): void
    {
        $laterCredit = CenterFundCredit::query()->where('center_id', $centerId)->whereNull('reversed_at')->whereDate('credited_on', '>', $date)->exists();
        $laterReturn = CenterBudgetWithdrawal::query()->where('center_id', $centerId)->whereNull('reversed_at')->whereDate('withdrawn_on', '>', $date)->exists();
        $laterInterest = CenterInterestSettlement::query()
            ->where('center_id', $centerId)
            ->whereDate('settled_on', '>', $date)
            ->when(
                \Illuminate\Support\Facades\Schema::hasColumn('center_interest_settlements', 'reversed_at'),
                fn ($query) => $query->whereNull('reversed_at'),
            )
            ->exists();
        if ($laterCredit || $laterReturn || $laterInterest) {
            throw ValidationException::withMessages(['withdrawn_on' => 'A backdated return cannot change a later settled financial period.']);
        }
    }

    private function allocateFifo(int $centerId, CenterBudgetWithdrawal $withdrawal, string $amount, string $date): void
    {
        $remaining = Money::decimal($amount);
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        if ($budget instanceof CenterBudget && $budget->isActive() && Money::isPositive($budget->opening_principal) && Money::isPositive($remaining)) {
            $already = '0.00';
            foreach ($this->activeRepayments($centerId)->where('opening_principal', true)->get() as $row) {
                $already = Money::add($already, $row->amount);
            }
            $openRemaining = Money::sub($budget->opening_principal, $already);
            if (Money::isPositive($openRemaining)) {
                $take = Money::compare($remaining, $openRemaining) > 0 ? $openRemaining : $remaining;
                CenterPrincipalRepayment::query()->create([
                    'center_id' => $centerId,
                    'center_budget_withdrawal_id' => $withdrawal->id,
                    'center_fund_credit_id' => null,
                    'amount' => $take,
                    'repaid_on' => $date,
                    'opening_principal' => true,
                ]);
                $remaining = Money::sub($remaining, $take);
            }
        }
        $lots = CenterFundCredit::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->where('remaining_principal', '>', 0)
            ->whereDate('credited_on', '<=', $date)
            ->orderBy('credited_on')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        foreach ($lots as $lot) {
            if (! Money::isPositive($remaining)) {
                break;
            }
            $take = Money::compare($remaining, $lot->remaining_principal) > 0
                ? Money::decimal($lot->remaining_principal)
                : $remaining;
            CenterPrincipalRepayment::query()->create([
                'center_id' => $centerId,
                'center_budget_withdrawal_id' => $withdrawal->id,
                'center_fund_credit_id' => $lot->id,
                'amount' => $take,
                'repaid_on' => $date,
                'opening_principal' => false,
            ]);
            $lot->update(['remaining_principal' => Money::sub($lot->remaining_principal, $take)]);
            $remaining = Money::sub($remaining, $take);
        }
        if (Money::isPositive($remaining)) {
            throw ValidationException::withMessages(['amount' => 'Principal repayment exceeded outstanding principal lots.']);
        }
    }

    private function ensureBudgetRow(int $centerId): CenterBudget
    {
        return CenterBudget::query()->firstOrCreate(
            ['center_id' => $centerId],
            ['opening_status' => 'unverified'],
        );
    }

    private function event(FundRaiseRequest $request, User $user, string $action, ?string $remarks): void
    {
        FundRaiseRequestEvent::query()->create([
            'fund_raise_request_id' => $request->id,
            'action' => $action,
            'requested_amount' => $request->requested_amount,
            'recommended_amount' => $request->recommended_amount,
            'approved_amount' => $request->approved_amount,
            'credited_amount' => $request->credited_amount,
            'remarks' => $remarks,
            'acted_by' => $user->id,
            'acted_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPayload(FundRaiseRequest $request): array
    {
        $request->loadMissing(['center', 'events.actor', 'directorApprovals']);

        return [
            'id' => $request->id,
            'center_id' => $request->center_id,
            'center_name' => $request->center?->name,
            'reference' => $request->reference,
            'status' => $request->status,
            'status_label' => $this->statusLabel($request->status),
            'requested_amount' => $request->requested_amount,
            'recommended_amount' => $request->recommended_amount,
            'approved_amount' => $request->approved_amount,
            'credited_amount' => $request->credited_amount,
            'remaining_approved' => $request->remainingApproved(),
            'requested_on' => $request->created_at?->toDateString(),
            'credit_status' => Money::isPositive($request->credited_amount) ? ($request->status === 'budget_credited' ? 'Credited' : 'Partially credited') : 'Not credited',
            'reason' => $request->reason,
            'coordinator_remarks' => $request->coordinator_remarks,
            'director_remarks' => $request->director_remarks,
            'financial_summary' => $this->calculator->snapshot((int) $request->center_id),
            'timeline' => $request->events->map(fn (FundRaiseRequestEvent $event): array => [
                'action' => $event->action,
                'requested_amount' => $event->requested_amount,
                'recommended_amount' => $event->recommended_amount,
                'approved_amount' => $event->approved_amount,
                'credited_amount' => $event->credited_amount,
                'remarks' => $event->remarks,
                'acted_by' => $event->actor?->name,
                'acted_at' => $event->acted_at?->toDateTimeString(),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function creditPayload(CenterFundCredit $credit): array
    {
        $review = $this->reviewSummary($credit);
        $snapshot = $this->calculator->snapshot((int) $credit->center_id);

        return [
            'id' => $credit->id,
            'center_id' => $credit->center_id,
            'center_name' => $credit->center?->name,
            'fund_raise_request_id' => $credit->fund_raise_request_id,
            'reference' => $credit->reference,
            'fund_reference' => \App\Support\CenterFundReference::display($credit->fund_reference ?? null, $credit->reference),
            'amount' => $credit->amount,
            'remaining_principal' => $credit->remaining_principal,
            'credited_on' => $credit->credited_on?->toDateString(),
            'actual_credit_date' => $credit->credited_on?->toDateString(),
            'system_entry_date' => $credit->created_at?->timezone('Asia/Kolkata')->toDateTimeString(),
            'credited_by' => $credit->creditedBy?->name,
            'direct_fund_authorization_id' => $credit->direct_fund_authorization_id,
            'utr' => $credit->utr,
            'utr_display' => BudgetPaymentReference::display($credit->utr, $credit->payment_mode),
            'payment_mode' => $credit->payment_mode,
            'remarks' => $credit->remarks,
            'reversed_at' => $credit->reversed_at?->toDateTimeString(),
            'monthly_rate' => $this->calculator->rateOn($credit->credited_on?->toDateString() ?? $this->calculator->businessDate()),
            'monthly_interest_amount' => $this->calculator->monthlyInterest(Money::decimal($credit->amount)),
            'review_status' => $review['review_status'],
            'review_status_label' => $review['review_status_label'],
            'director_response' => $review['director_response'],
            'coordinator_response' => $review['coordinator_response'],
            'acknowledgement_history' => $review['history'],
        ];
    }

    private function loadCreditRelations(CenterFundCredit $credit): CenterFundCredit
    {
        $credit->loadMissing(['creditedBy', 'center']);
        if (\Illuminate\Support\Facades\Schema::hasTable('center_fund_credit_acknowledgements')) {
            $credit->loadMissing(['acknowledgements']);
        }

        return $credit;
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    private function enrichLedgerReview(array $entries): array
    {
        $ids = [];
        foreach ($entries as $row) {
            if (($row['transaction_type'] ?? '') === 'company_fund_credit' && ! empty($row['source_id'])) {
                $ids[] = (int) $row['source_id'];
            }
        }
        $returnIds = [];
        foreach ($entries as $row) {
            if ($this->ledgerRowIsFundReturn($row) && ! empty($row['source_id'])) {
                $returnIds[] = (int) $row['source_id'];
            }
        }
        $credits = $ids === []
            ? collect()
            : CenterFundCredit::query()->whereIn('id', array_unique($ids))->get()->keyBy('id');
        $returns = $returnIds === []
            ? collect()
            : CenterBudgetWithdrawal::query()->whereIn('id', array_unique($returnIds))->get()->keyBy('id');

        foreach ($entries as &$row) {
            if (($row['transaction_type'] ?? '') === 'company_fund_credit') {
                $credit = $credits->get((int) ($row['source_id'] ?? 0));
                if (! $credit instanceof CenterFundCredit) {
                    continue;
                }
                $review = $this->reviewSummary($this->loadCreditRelations($credit));
                $row['credit_id'] = $credit->id;
                $row['review_status'] = $review['review_status'];
                $row['review_status_label'] = $review['review_status_label'];
                continue;
            }
            if (! $this->ledgerRowIsFundReturn($row)) {
                continue;
            }
            $withdrawal = $returns->get((int) ($row['source_id'] ?? 0));
            if (! $withdrawal instanceof CenterBudgetWithdrawal) {
                continue;
            }
            $review = $this->returnReviewSummary($withdrawal);
            $row['return_id'] = $withdrawal->id;
            $row['review_status'] = $review['review_status'];
            $row['review_status_label'] = $review['review_status_label'];
        }
        unset($row);

        return $entries;
    }

    /**
     * @return array<string, mixed>
     */
    private function reviewSummary(CenterFundCredit $credit): array
    {
        $history = [];
        $director = null;
        $coordinator = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('center_fund_credit_acknowledgements')) {
            $credit->loadMissing(['acknowledgements']);
            foreach ($credit->acknowledgements->sortBy('responded_at') as $row) {
                $item = [
                    'responder_name' => $row->responder_name,
                    'responder_role' => $row->responder_role,
                    'responder_role_label' => $row->responder_role === 'director' ? 'Director' : 'Center Coordinator',
                    'response' => $row->response,
                    'response_label' => $row->response === 'agreed' ? 'Agreed' : 'Disagreed',
                    'reason' => $row->reason,
                    'responded_at' => $row->responded_at?->timezone('Asia/Kolkata')->toDateTimeString(),
                ];
                $history[] = $item;
                if ($row->responder_role === 'director') {
                    $director = $item;
                }
                if ($row->responder_role === 'center_coordinator') {
                    $coordinator = $item;
                }
            }
        }
        $disputed = ($director['response'] ?? '') === 'disagreed' || ($coordinator['response'] ?? '') === 'disagreed';
        $acknowledged = ($director['response'] ?? '') === 'agreed' && ($coordinator['response'] ?? '') === 'agreed';
        $status = $disputed ? 'disputed' : ($acknowledged ? 'acknowledged' : 'pending_review');

        return [
            'review_status' => $status,
            'review_status_label' => match ($status) {
                'acknowledged' => 'Acknowledged',
                'disputed' => 'Disputed',
                default => 'Pending Review',
            },
            'director_response' => $director ?? [
                'responder_role' => 'director',
                'responder_role_label' => 'Director',
                'response' => 'pending',
                'response_label' => 'Pending',
            ],
            'coordinator_response' => $coordinator ?? [
                'responder_role' => 'center_coordinator',
                'responder_role_label' => 'Center Coordinator',
                'response' => 'pending',
                'response_label' => 'Pending',
            ],
            'history' => $history,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function authorizationPayload(CenterDirectFundAuthorization $authorization): array
    {
        $authorization->loadMissing(['center', 'authorizer']);

        return [
            'id' => $authorization->id,
            'center_id' => $authorization->center_id,
            'center_name' => $authorization->center?->name,
            'reference' => $authorization->reference,
            'status' => $authorization->status,
            'amount' => $authorization->amount,
            'credited_amount' => $authorization->credited_amount,
            'remaining_amount' => $authorization->remainingAmount(),
            'reason' => $authorization->reason,
            'remarks' => $authorization->remarks,
            'authorized_by' => $authorization->authorizer?->name,
            'authorized_at' => $authorization->authorized_at?->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function withdrawalRequestPayload(BudgetWithdrawalRequest $request): array
    {
        return [
            'id' => $request->id,
            'center_id' => $request->center_id,
            'reference' => $request->reference,
            'status' => $request->status,
            'requested_amount' => $request->requested_amount,
            'approved_amount' => $request->approved_amount,
            'reason' => $request->reason,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function withdrawalPayload(CenterBudgetWithdrawal $withdrawal): array
    {
        return [
            'id' => $withdrawal->id,
            'center_id' => $withdrawal->center_id,
            'reference' => $withdrawal->reference,
            'amount' => $withdrawal->amount,
            'principal_repaid' => $withdrawal->principal_repaid,
            'interest_paid' => $withdrawal->interest_paid ?? '0.00',
            'surplus_returned' => $withdrawal->surplus_returned,
            'withdrawn_on' => $withdrawal->withdrawn_on?->toDateString(),
            'payment_mode' => $withdrawal->payment_mode,
            'utr' => $withdrawal->utr,
            'utr_display' => BudgetPaymentReference::display($withdrawal->utr, $withdrawal->payment_mode),
            'center_fund_credit_id' => $withdrawal->center_fund_credit_id,
            'opening_principal' => (bool) $withdrawal->opening_principal,
            'selected_fund_id' => $withdrawal->opening_principal ? 'opening' : ($withdrawal->center_fund_credit_id ? (string) $withdrawal->center_fund_credit_id : null),
        ] + $this->returnReviewSummary($withdrawal);
    }

    /**
     * @param  list<array<string, mixed>>  $centers
     * @return array<string, mixed>
     */
    private function consolidate(array $centers): array
    {
        $keys = [
            'available_budget', 'actual_available_budget', 'total_company_fund_credited', 'total_income_received', 'total_paid_expenses',
            'reserved_budget', 'total_withdrawal_to_company', 'outstanding_company_principal',
            'current_monthly_interest', 'total_accrued_interest', 'interest_paid', 'outstanding_accrued_interest',
            'balance_outstanding', 'principal_returned',
        ];
        $summary = [
            'pending_fund_raise_requests' => 0,
            'activated' => false,
            'as_of' => $centers[0]['as_of'] ?? null,
        ];
        foreach ($keys as $key) {
            $summary[$key] = '0.00';
        }
        foreach ($centers as $center) {
            foreach ($keys as $key) {
                $summary[$key] = Money::add($summary[$key], $center[$key] ?? '0.00');
            }
            $summary['pending_fund_raise_requests'] += (int) ($center['pending_fund_raise_requests'] ?? 0);
            $summary['activated'] = $summary['activated'] || (bool) ($center['activated'] ?? false);
        }

        return $summary;
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'pending_center_coordinator' => 'Pending Coordinator',
            'pending_director_approval' => 'Pending Director',
            'approved_pending_budget_credit' => 'Approved – Pending Credit',
            'partially_credited' => 'Approved – Pending Credit',
            'budget_credited' => 'Credited',
            'rejected' => 'Rejected',
            'returned_for_correction' => 'Returned for Correction',
            default => $status,
        };
    }

    private function resolveCenterId(User $user, mixed $centerId): int
    {
        $ids = $this->access->centerIds($user);
        if ($centerId !== null && (int) $centerId > 0) {
            return (int) $centerId;
        }
        if (count($ids) === 1) {
            return $ids[0];
        }
        throw ValidationException::withMessages(['center_id' => 'Select a center.']);
    }

    private function money(mixed $value, string $field, bool $allowZero = false): string
    {
        try {
            $amount = Money::decimal($value);
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'Enter a valid amount.']);
        }
        if ($allowZero ? Money::compare($amount, '0.00') < 0 : ! Money::isPositive($amount)) {
            throw ValidationException::withMessages([$field => 'Enter an amount greater than zero.']);
        }

        return $amount;
    }

    private function date(mixed $value, string $field): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            throw ValidationException::withMessages([$field => 'Enter the date.']);
        }

        return $this->calculator->businessDate($raw);
    }

    private function nullable(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function nextReference(string $prefix): string
    {
        return sprintf('%s-%s-%s', $prefix, AttendanceCalendar::today()->format('Ymd'), strtoupper(substr(str()->uuid()->toString(), 0, 8)));
    }

    private function paymentMode(mixed $value): string
    {
        $mode = trim((string) $value);
        if ($mode === '') {
            return 'bank_transfer';
        }
        return BudgetPaymentReference::normalizeMode($mode);
    }

    /**
     * @param  list<UploadedFile>  $documents
     */
    private function postFundCredit(
        User $user,
        int $centerId,
        string $amount,
        string $date,
        ?string $utr,
        string $paymentMode,
        ?string $remarks,
        ?string $key,
        array $documents,
        ?int $requestId,
        ?int $authorizationId,
    ): CenterFundCredit {
        $this->assertFundCreditAllowed($centerId, $amount, $date, $utr, $paymentMode);
        $this->ensureBudgetRow($centerId);
        CenterBudget::query()->where('center_id', $centerId)->lockForUpdate()->first();
        try {
            $payload = [
                'center_id' => $centerId,
                'fund_raise_request_id' => $requestId,
                'direct_fund_authorization_id' => $authorizationId,
                'reference' => $this->nextReference('FC'),
                'amount' => $amount,
                'remaining_principal' => $amount,
                'credited_on' => $date,
                'payment_mode' => $paymentMode,
                'utr' => $utr,
                'remarks' => $remarks,
                'idempotency_key' => $key,
                'credited_by' => $user->id,
            ];
            if (\App\Support\CenterFundReference::enabled()) {
                $payload['fund_reference'] = \App\Support\CenterFundReference::next($date);
            }
            $credit = CenterFundCredit::query()->create($payload);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $key !== null ? CenterFundCredit::query()->where('idempotency_key', $key)->first() : null;
            if ($existing instanceof CenterFundCredit) {
                return $existing;
            }
            throw $exception;
        }
        $file = collect($documents)->first(fn ($document) => $document instanceof UploadedFile);
        if ($file instanceof UploadedFile) {
            $path = $file->store('budget-credits', 'public');
            $credit->update([
                'document_disk' => 'public',
                'document_path' => $path,
                'document_name' => $file->getClientOriginalName(),
            ]);
        }
        $this->ledger->postBudget(
            $centerId,
            $date,
            'company_fund_credit',
            $credit->reference,
            'Company fund credit '.$credit->reference,
            '0.00',
            $amount,
            CenterFundCredit::class,
            (int) $credit->id,
            'fund-credit:'.$credit->id,
            $user,
        );
        $this->ledger->postPrincipal(
            $centerId,
            $date,
            'fund_credit',
            $credit->reference,
            $amount,
            '0.00',
            CenterFundCredit::class,
            (int) $credit->id,
        );
        $this->recalculateAfterFundCredit($centerId, $date);

        return $credit;
    }

    private function assertFundCreditAllowed(int $centerId, string $amount, string $date, ?string $utr, string $paymentMode): void
    {
        $today = $this->calculator->businessDate();
        if ($date > $today) {
            throw ValidationException::withMessages(['credited_on' => 'Actual Credit Date cannot be in the future.']);
        }
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        $openingDate = $budget?->opening_as_of?->toDateString();
        if ($budget instanceof CenterBudget && $budget->opening_status === 'verified' && $openingDate !== null && $date <= $openingDate) {
            throw ValidationException::withMessages(['credited_on' => 'A fund credit cannot be dated on or before the verified opening balance date.']);
        }
        if ($utr !== null && CenterFundCredit::query()->where('center_id', $centerId)->where('utr', $utr)->whereNull('reversed_at')->exists()) {
            throw ValidationException::withMessages(['utr' => BudgetPaymentReference::duplicateMessage($paymentMode)]);
        }
        $duplicate = CenterFundCredit::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->where('amount', $amount)
            ->whereDate('credited_on', $date)
            ->where('payment_mode', $paymentMode)
            ->when(
                $utr !== null,
                fn ($query) => $query->where('utr', $utr),
                fn ($query) => $query->whereNull('utr'),
            )
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['amount' => 'This fund credit matches an existing transaction for the same center, amount, date, and reference.']);
        }
        $laterReturn = CenterBudgetWithdrawal::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->whereDate('withdrawn_on', '>', $date)
            ->exists();
        $laterInterest = CenterInterestSettlement::query()
            ->where('center_id', $centerId)
            ->whereDate('settled_on', '>', $date)
            ->when(
                \Illuminate\Support\Facades\Schema::hasColumn('center_interest_settlements', 'reversed_at'),
                fn ($query) => $query->whereNull('reversed_at'),
            )
            ->exists();
        if ($laterReturn || $laterInterest) {
            throw ValidationException::withMessages(['credited_on' => 'A historical fund credit cannot change a later settled return or interest payment. Use the authorized reversal or correction process first.']);
        }
    }

    private function recalculateAfterFundCredit(int $centerId, string $date): void
    {
        $this->replayFifoAllocations($centerId, $date);
        $this->ledger->rebuildRunningBalances($centerId);
        $this->ledger->rebuildPrincipalSnapshots($centerId);
    }

    private function replayFifoAllocations(int $centerId, string $date): void
    {
        $laterOrSameDayReturn = CenterBudgetWithdrawal::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->whereDate('withdrawn_on', '>=', $date)
            ->exists();
        if (! $laterOrSameDayReturn) {
            return;
        }
        $withdrawals = CenterBudgetWithdrawal::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->orderBy('withdrawn_on')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        if ($withdrawals->isEmpty()) {
            return;
        }
        $hasReversedAt = \Illuminate\Support\Facades\Schema::hasColumn('center_principal_repayments', 'reversed_at');
        foreach ($this->activeRepayments($centerId)->lockForUpdate()->get() as $repayment) {
            if ($hasReversedAt) {
                $repayment->update(['reversed_at' => now()]);
            } else {
                $repayment->delete();
            }
        }
        foreach (CenterFundCredit::query()->where('center_id', $centerId)->whereNull('reversed_at')->lockForUpdate()->get() as $credit) {
            $credit->update(['remaining_principal' => $credit->amount]);
        }
        foreach ($withdrawals as $withdrawal) {
            $principal = Money::decimal($withdrawal->principal_repaid ?? '0.00');
            if (! Money::isPositive($principal)) {
                continue;
            }
            $date = $withdrawal->withdrawn_on?->toDateString() ?? $this->calculator->businessDate();
            if ($this->withdrawalHasSelectedFund($withdrawal)) {
                $this->allocateSelectedFund($centerId, $withdrawal, $principal, $date, [
                    'fund_id' => $withdrawal->opening_principal ? 'opening' : (string) $withdrawal->center_fund_credit_id,
                    'credit_id' => $withdrawal->opening_principal ? null : (int) $withdrawal->center_fund_credit_id,
                    'opening' => (bool) $withdrawal->opening_principal,
                ]);
            } else {
                $this->allocateFifo($centerId, $withdrawal, $principal, $date);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{fund_id: string, credit_id: int|null, opening: bool}
     */
    private function selectedReturnFund(array $payload): array
    {
        $raw = trim((string) ($payload['fund_id'] ?? $payload['selected_fund_id'] ?? $payload['center_fund_credit_id'] ?? ''));
        if ($raw === '') {
            throw ValidationException::withMessages(['fund_id' => 'Select the original fund credit.']);
        }
        if ($raw === 'opening') {
            return ['fund_id' => 'opening', 'credit_id' => null, 'opening' => true];
        }
        if (! ctype_digit($raw) || (int) $raw <= 0) {
            throw ValidationException::withMessages(['fund_id' => 'Select the original fund credit.']);
        }

        return ['fund_id' => $raw, 'credit_id' => (int) $raw, 'opening' => false];
    }

    /**
     * @param  array{fund_id: string, credit_id: int|null, opening: bool}  $selectedFund
     * @return array<string, mixed>
     */
    private function selectedFundBalance(int $centerId, string $date, array $selectedFund): array
    {
        foreach ($this->calculator->fundWiseDetails($centerId, $date) as $lot) {
            if ((string) $lot['lot_id'] !== $selectedFund['fund_id']) {
                continue;
            }

            return [
                'fund_id' => (string) $lot['lot_id'],
                'reference' => $lot['reference'],
                'original_credit_date' => $lot['original_credit_date'],
                'original_amount' => $lot['original_amount'],
                'remaining_principal' => $lot['principal_outstanding'],
                'interest_rate' => $this->calculator->rateOn($date),
            ];
        }

        throw ValidationException::withMessages(['fund_id' => 'Select an eligible original fund credit.']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function allocateInterestOldestFirst(int $centerId, string $cutoff, string $returnDate, string $amount): array
    {
        $remaining = Money::decimal($amount);
        $rows = [];
        $lots = $this->interestLotsForReturn($centerId, $cutoff, $returnDate);
        usort($lots, function (array $left, array $right): int {
            return [$left['original_credit_date'] ?? '', $left['lot_id'] ?? '']
                <=> [$right['original_credit_date'] ?? '', $right['lot_id'] ?? ''];
        });
        foreach ($lots as $lot) {
            if (! Money::isPositive($remaining)) {
                break;
            }
            $due = Money::decimal($lot['interest_outstanding'] ?? '0.00');
            if (! Money::isPositive($due)) {
                continue;
            }
            $take = Money::compare($remaining, $due) > 0 ? $due : $remaining;
            $rows[] = [
                'fund_id' => (string) $lot['lot_id'],
                'reference' => $lot['reference'],
                'original_credit_date' => $lot['original_credit_date'],
                'interest_payment' => $take,
                'opening' => ($lot['lot_id'] ?? '') === 'opening',
                'center_fund_credit_id' => ($lot['lot_id'] ?? '') === 'opening' ? null : (int) $lot['lot_id'],
            ];
            $remaining = Money::sub($remaining, $take);
        }
        if (Money::isPositive($remaining) && $lots !== []) {
            if ($rows === []) {
                $lot = $lots[0];
                $rows[] = [
                    'fund_id' => (string) $lot['lot_id'],
                    'reference' => $lot['reference'],
                    'original_credit_date' => $lot['original_credit_date'],
                    'interest_payment' => $remaining,
                    'opening' => ($lot['lot_id'] ?? '') === 'opening',
                    'center_fund_credit_id' => ($lot['lot_id'] ?? '') === 'opening' ? null : (int) $lot['lot_id'],
                ];
            } else {
                $rows[0]['interest_payment'] = Money::add($rows[0]['interest_payment'], $remaining);
            }
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function interestLotsForReturn(int $centerId, string $cutoff, string $returnDate): array
    {
        $lots = $this->calculator->fundWiseDetails($centerId, $cutoff);
        $paidByLot = [];
        $allocatedSameDay = '0.00';
        if (\Illuminate\Support\Facades\Schema::hasTable('center_interest_payment_allocations')) {
            foreach (CenterInterestPaymentAllocation::query()
                ->where('center_id', $centerId)
                ->whereDate('allocated_on', '>', $cutoff)
                ->whereDate('allocated_on', '<=', $returnDate)
                ->get() as $row) {
                $lotId = $row->opening_principal ? 'opening' : (string) $row->center_fund_credit_id;
                $paidByLot[$lotId] = Money::add($paidByLot[$lotId] ?? '0.00', $row->amount);
                $allocatedSameDay = Money::add($allocatedSameDay, $row->amount);
            }
        }
        $settledCutoff = $this->calculator->snapshot($centerId, $cutoff)['interest_settled'] ?? '0.00';
        $settledReturn = $this->calculator->snapshot($centerId, $returnDate)['interest_settled'] ?? '0.00';
        $unallocatedSameDay = Money::sub(Money::sub($settledReturn, $settledCutoff), $allocatedSameDay);
        if (Money::compare($unallocatedSameDay, '0.00') < 0) {
            $unallocatedSameDay = '0.00';
        }
        usort($lots, function (array $left, array $right): int {
            return [$left['original_credit_date'] ?? '', $left['lot_id'] ?? '']
                <=> [$right['original_credit_date'] ?? '', $right['lot_id'] ?? ''];
        });
        foreach ($lots as &$lot) {
            $due = Money::decimal($lot['interest_outstanding'] ?? '0.00');
            $paid = $paidByLot[(string) ($lot['lot_id'] ?? '')] ?? '0.00';
            $due = Money::compare($paid, $due) > 0 ? '0.00' : Money::sub($due, $paid);
            if (Money::isPositive($unallocatedSameDay) && Money::isPositive($due)) {
                $take = Money::compare($unallocatedSameDay, $due) > 0 ? $due : $unallocatedSameDay;
                $due = Money::sub($due, $take);
                $unallocatedSameDay = Money::sub($unallocatedSameDay, $take);
            }
            $lot['interest_outstanding'] = $due;
        }
        unset($lot);

        return $lots;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function ledgerRowIsFundReturn(array $row): bool
    {
        if (! in_array($row['transaction_type'] ?? '', ['interest_payment', 'principal_return', 'withdrawal_to_company'], true)) {
            return false;
        }
        $sourceType = (string) ($row['source_type'] ?? '');

        return $sourceType === CenterBudgetWithdrawal::class || $sourceType === 'withdrawal';
    }

    /**
     * @param  list<array<string, mixed>>  $allocations
     */
    private function storeInterestAllocations(int $centerId, CenterInterestSettlement $settlement, CenterBudgetWithdrawal $withdrawal, array $allocations, string $date): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('center_interest_payment_allocations')) {
            return;
        }
        foreach ($allocations as $row) {
            CenterInterestPaymentAllocation::query()->create([
                'center_id' => $centerId,
                'center_interest_settlement_id' => $settlement->id,
                'center_budget_withdrawal_id' => $withdrawal->id,
                'center_fund_credit_id' => $row['center_fund_credit_id'],
                'opening_principal' => (bool) $row['opening'],
                'amount' => $row['interest_payment'],
                'allocated_on' => $date,
            ]);
        }
    }

    /**
     * @param  array{fund_id: string, credit_id: int|null, opening: bool}  $selectedFund
     */
    private function allocateSelectedFund(int $centerId, CenterBudgetWithdrawal $withdrawal, string $amount, string $date, array $selectedFund): void
    {
        if ($selectedFund['opening']) {
            CenterPrincipalRepayment::query()->create([
                'center_id' => $centerId,
                'center_budget_withdrawal_id' => $withdrawal->id,
                'center_fund_credit_id' => null,
                'amount' => $amount,
                'repaid_on' => $date,
                'opening_principal' => true,
            ]);

            return;
        }
        $lot = CenterFundCredit::query()->whereKey($selectedFund['credit_id'])->lockForUpdate()->first();
        if (! $lot instanceof CenterFundCredit || (int) $lot->center_id !== $centerId || $lot->reversed_at !== null) {
            throw ValidationException::withMessages(['fund_id' => 'Select an eligible original fund credit.']);
        }
        $balance = $this->selectedFundBalance($centerId, $date, $selectedFund);
        if (Money::compare($amount, $balance['remaining_principal']) > 0) {
            throw ValidationException::withMessages(['amount' => 'Principal return cannot exceed the selected fund outstanding principal.']);
        }
        CenterPrincipalRepayment::query()->create([
            'center_id' => $centerId,
            'center_budget_withdrawal_id' => $withdrawal->id,
            'center_fund_credit_id' => $lot->id,
            'amount' => $amount,
            'repaid_on' => $date,
            'opening_principal' => false,
        ]);
        $lot->update(['remaining_principal' => Money::sub($balance['remaining_principal'], $amount)]);
    }

    private function withdrawalHasSelectedFund(CenterBudgetWithdrawal $withdrawal): bool
    {
        return (bool) $withdrawal->opening_principal || (int) $withdrawal->center_fund_credit_id > 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function returnReviewSummary(CenterBudgetWithdrawal $withdrawal): array
    {
        $history = [];
        $director = null;
        $coordinator = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('center_budget_withdrawal_acknowledgements')) {
            $withdrawal->loadMissing(['acknowledgements']);
            foreach ($withdrawal->acknowledgements->sortBy('responded_at') as $row) {
                $item = [
                    'responder_name' => $row->responder_name,
                    'responder_role' => $row->responder_role,
                    'responder_role_label' => $row->responder_role === 'director' ? 'Director' : 'Center Coordinator',
                    'response' => $row->response,
                    'response_label' => $row->response === 'agreed' ? 'Agreed' : 'Disagreed',
                    'reason' => $row->reason,
                    'responded_at' => $row->responded_at?->timezone('Asia/Kolkata')->toDateTimeString(),
                ];
                $history[] = $item;
                if ($row->responder_role === 'director') {
                    $director = $item;
                }
                if ($row->responder_role === 'center_coordinator') {
                    $coordinator = $item;
                }
            }
        }
        $disputed = ($director['response'] ?? '') === 'disagreed' || ($coordinator['response'] ?? '') === 'disagreed';
        $acknowledged = ($director['response'] ?? '') === 'agreed' && ($coordinator['response'] ?? '') === 'agreed';
        $status = $disputed ? 'disputed' : ($acknowledged ? 'acknowledged' : 'pending_review');

        return [
            'review_status' => $status,
            'review_status_label' => match ($status) {
                'acknowledged' => 'Acknowledged',
                'disputed' => 'Disputed',
                default => 'Pending Review',
            },
            'director_response' => $director ?? [
                'responder_role' => 'director',
                'responder_role_label' => 'Director',
                'response' => 'pending',
                'response_label' => 'Pending',
            ],
            'coordinator_response' => $coordinator ?? [
                'responder_role' => 'center_coordinator',
                'responder_role_label' => 'Center Coordinator',
                'response' => 'pending',
                'response_label' => 'Pending',
            ],
            'acknowledgement_history' => $history,
        ];
    }
}
