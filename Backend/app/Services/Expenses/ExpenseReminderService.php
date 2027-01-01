<?php

namespace App\Services\Expenses;

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\DeviceToken;
use App\Models\ExpenseClaim;
use App\Models\ExpenseReminder;
use App\Models\User;
use App\Services\Notifications\FcmHttpClient;
use App\Support\Money;
use App\Support\NotificationRoutes;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ExpenseReminderService
{
    public function __construct(
        private readonly ExpenseClaimService $claims,
        private readonly ExpenseApproverResolver $approvers,
        private readonly ExpenseDirectorApprovals $directors,
        private readonly FcmHttpClient $fcm = new FcmHttpClient,
    ) {}

    public function ready(): bool
    {
        return Schema::hasTable('expense_reminders');
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(?User $user, ExpenseClaim $claim): array
    {
        $stage = $this->currentStage($claim);
        $recipients = $stage === null ? collect() : $this->recipients($claim, $stage);
        $since = $stage === null ? null : $this->pendingSince($claim, $stage);
        $last = $stage === null ? null : $this->lastReminder($claim, $stage['key']);
        $cooldownUntil = $last?->sent_at?->copy()->addMinutes($this->cooldownMinutes());

        return [
            'available' => $this->ready(),
            'can_send' => $user instanceof User && $this->canSend($user, $claim),
            'pending_with_role' => $stage['role'] ?? null,
            'pending_with_user' => $recipients->map(fn (User $recipient): string => $recipient->name)->filter()->implode(', ') ?: null,
            'pending_since' => $since?->toDateTimeString(),
            'pending_since_label' => $since === null ? null : $this->durationLabel($since),
            'last_reminder_at' => $last?->sent_at?->timezone('Asia/Kolkata')->toDateTimeString(),
            'last_reminder_label' => $last?->sent_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'cooldown_until' => $cooldownUntil !== null && $cooldownUntil->isFuture()
                ? $cooldownUntil->timezone('Asia/Kolkata')->toDateTimeString()
                : null,
            'pending_amount' => $this->pendingAmount($claim),
            'stage' => $stage['key'] ?? null,
            'stage_label' => $stage['label'] ?? null,
            'history' => $this->history($claim),
        ];
    }

    public function canSend(User $user, ExpenseClaim $claim): bool
    {
        if (! $this->ready() || ! $this->isActionable($claim)) {
            return false;
        }

        try {
            $this->claims->assertCanView($user, $claim);
        } catch (Throwable) {
            return false;
        }

        if ($this->pendingWithCurrentFinance($user, $claim)) {
            return false;
        }

        return $this->isAssociated($user, $claim);
    }

    /**
     * @return array<string, mixed>
     */
    public function send(User $sender, ExpenseClaim $claim): array
    {
        if (! $this->ready()) {
            throw ValidationException::withMessages([
                'reminder' => 'Reminder history is not available yet.',
            ]);
        }

        $lock = Cache::lock('expense-reminder:'.$claim->id, 15);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'reminder' => 'A reminder is already being sent for this expense.',
            ]);
        }

        try {
            return DB::transaction(function () use ($sender, $claim): array {
                $claim = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
                $claim->load($this->claims->relations());
                $this->claims->assertCanView($sender, $claim);

                if (! $this->isAssociated($sender, $claim) || $this->pendingWithCurrentFinance($sender, $claim)) {
                    abort(403, 'You cannot send a reminder for this expense.');
                }

                $stage = $this->currentStage($claim);
                if ($stage === null || ! $this->isActionable($claim)) {
                    throw ValidationException::withMessages([
                        'reminder' => 'This expense is no longer waiting for approval or payment.',
                    ]);
                }

                $last = $this->lastReminder($claim, $stage['key']);
                if ($last?->sent_at !== null && $last->sent_at->gt(now()->subMinutes($this->cooldownMinutes()))) {
                    $until = $last->sent_at->copy()->addMinutes($this->cooldownMinutes())->timezone('Asia/Kolkata')->format('d M Y, h:i A');
                    throw ValidationException::withMessages([
                        'reminder' => 'A reminder was already sent for this stage. Try again after '.$until.'.',
                    ]);
                }

                $recipients = $this->recipients($claim, $stage)
                    ->reject(fn (User $user): bool => (int) $user->id === (int) $sender->id)
                    ->values();
                if ($recipients->isEmpty()) {
                    throw ValidationException::withMessages([
                        'reminder' => 'No responsible recipient is assigned for the current stage.',
                    ]);
                }

                $delivered = [];
                foreach ($recipients as $recipient) {
                    $notification = $this->notify($sender, $recipient, $claim, $stage);
                    if ($notification === null) {
                        continue;
                    }
                    ExpenseReminder::query()->create([
                        'expense_claim_id' => $claim->id,
                        'sender_user_id' => $sender->id,
                        'recipient_user_id' => $recipient->id,
                        'stage' => $stage['key'],
                        'stage_label' => $stage['label'],
                        'sent_at' => now(),
                        'app_notification_id' => $notification->id,
                    ]);
                    $delivered[] = $recipient->name;
                }

                if ($delivered === []) {
                    throw ValidationException::withMessages([
                        'reminder' => 'The reminder could not be delivered.',
                    ]);
                }

                $fresh = $claim->fresh($this->claims->relations()) ?? $claim;

                return [
                    'delivered' => $delivered,
                    'failed' => [],
                    'message' => 'Reminder sent to '.implode(', ', $delivered).'.',
                    'claim' => $this->claims->present($fresh),
                ];
            });
        } finally {
            $lock->release();
        }
    }

    public function isActionable(ExpenseClaim $claim): bool
    {
        if ($claim->status === ExpenseClaimStatus::Draft
            || $claim->status === ExpenseClaimStatus::Rejected
            || $claim->isFullyPaid()) {
            return false;
        }

        if ($claim->isPartiallyPaid()) {
            return true;
        }

        if ($claim->pendingApprovalLevel() !== null) {
            return true;
        }

        return $claim->status === ExpenseClaimStatus::Approved
            && $claim->payment_status === ExpensePaymentStatus::Unpaid;
    }

    /**
     * @return array{key: string, label: string, role: string, payment: bool}|null
     */
    private function currentStage(ExpenseClaim $claim): ?array
    {
        if (! $this->isActionable($claim)) {
            return null;
        }

        $level = $claim->pendingApprovalLevel();
        if ($level !== null) {
            return match ($level) {
                1 => ['key' => 'pending_center_manager', 'label' => 'Pending Center Manager Approval', 'role' => 'Center Manager', 'payment' => false],
                2 => ['key' => 'pending_center_coordinator', 'label' => 'Pending Center Coordinator Approval', 'role' => 'Center Coordinator', 'payment' => false],
                3 => ['key' => 'pending_director', 'label' => 'Pending Director Approval', 'role' => 'Director', 'payment' => false],
                default => ['key' => 'pending_admin', 'label' => 'Pending Admin Approval', 'role' => 'Admin', 'payment' => false],
            };
        }

        if ($claim->isPartiallyPaid()
            || ($claim->status === ExpenseClaimStatus::Approved && $claim->payment_status === ExpensePaymentStatus::Unpaid)) {
            return [
                'key' => 'pending_payment',
                'label' => 'Approved – Pending Payment',
                'role' => 'Finance Team',
                'payment' => true,
            ];
        }

        return null;
    }

    /**
     * @param  array{key: string, label: string, role: string, payment: bool}  $stage
     * @return Collection<int, User>
     */
    private function recipients(ExpenseClaim $claim, array $stage): Collection
    {
        $claim->loadMissing(['center', 'createdBy']);
        $claimantId = (int) $claim->created_by_user_id;
        $center = $claim->center;

        $users = match ($stage['key']) {
            'pending_center_manager' => $center === null ? collect() : $this->approvers->managers($center, $claimantId),
            'pending_center_coordinator' => $center === null ? collect() : $this->approvers->coordinators($center, $claimantId),
            'pending_director' => $this->directors->pendingDirectors($claim),
            'pending_admin' => $this->approvers->admins($claimantId),
            'pending_payment' => $this->financeHandlers($claim),
            default => collect(),
        };

        return $users
            ->filter(fn (mixed $user): bool => $user instanceof User && $user->is_active === true)
            ->unique('id')
            ->values();
    }

    /**
     * @return Collection<int, User>
     */
    private function financeHandlers(ExpenseClaim $claim): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->where('role', UserRole::FinanceTeam->value)
            ->where('id', '!=', (int) $claim->created_by_user_id)
            ->whereHas('financeCenters', fn ($centers) => $centers->where('centers.id', (int) $claim->center_id))
            ->orderBy('id')
            ->get();
    }

    private function pendingWithCurrentFinance(User $user, ExpenseClaim $claim): bool
    {
        if (! $user->isFinanceTeam()) {
            return false;
        }

        $stage = $this->currentStage($claim);
        if (($stage['key'] ?? null) !== 'pending_payment') {
            return false;
        }

        if ($this->financeHandlers($claim)->contains(fn (User $handler): bool => (int) $handler->id === (int) $user->id)) {
            return true;
        }

        return $user->financeCenters()->where('centers.id', (int) $claim->center_id)->exists();
    }

    private function isAssociated(User $user, ExpenseClaim $claim): bool
    {
        if ((int) $claim->created_by_user_id === (int) $user->id || $user->isAdmin()) {
            return true;
        }
        if ($this->claims->userHasApproved($user, $claim) || $this->claims->canDecide($user, $claim)) {
            return true;
        }
        if ($user->isFinanceTeam()) {
            return $user->financeCenters()->where('centers.id', (int) $claim->center_id)->exists()
                || $this->claims->canRecordPayment($user, $claim);
        }

        return $user->isDirector()
            || $user->isCenterCoordinator()
            || $user->isCenterManager()
            || $user->isProjectHead();
    }

    /**
     * @param  array{key: string, label: string, role: string, payment: bool}  $stage
     */
    private function pendingSince(ExpenseClaim $claim, array $stage): ?CarbonInterface
    {
        $claim->loadMissing('approvals');
        if ($stage['payment']) {
            return $claim->final_approved_at
                ?? $claim->approvals->sortByDesc('created_at')->first()?->created_at
                ?? $claim->submitted_at
                ?? $claim->created_at;
        }

        $level = $claim->pendingApprovalLevel() ?? 1;
        $previous = $claim->approvals
            ->filter(fn ($approval): bool => $approval->action === 'approved' && (int) $approval->level < $level)
            ->sortByDesc('created_at')
            ->first();

        return $previous?->created_at ?? $claim->submitted_at ?? $claim->created_at;
    }

    /**
     * @return list<array{sent_at: ?string, sent_label: ?string, sender: ?string, recipient: ?string, stage_label: ?string}>
     */
    private function history(ExpenseClaim $claim): array
    {
        if (! $this->ready()) {
            return [];
        }

        return ExpenseReminder::query()
            ->with(['sender', 'recipient'])
            ->where('expense_claim_id', $claim->id)
            ->latest('sent_at')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (ExpenseReminder $reminder): array => [
                'sent_at' => $reminder->sent_at?->timezone('Asia/Kolkata')->toDateTimeString(),
                'sent_label' => $reminder->sent_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'sender' => $reminder->sender?->name,
                'recipient' => $reminder->recipient?->name,
                'stage_label' => $reminder->stage_label,
            ])
            ->values()
            ->all();
    }

    private function lastReminder(ExpenseClaim $claim, string $stage): ?ExpenseReminder
    {
        if (! $this->ready()) {
            return null;
        }

        return ExpenseReminder::query()
            ->where('expense_claim_id', $claim->id)
            ->where('stage', $stage)
            ->latest('sent_at')
            ->latest('id')
            ->first();
    }

    private function pendingAmount(ExpenseClaim $claim): string
    {
        $claim->loadMissing('payment');
        $paid = (float) ($claim->payment?->amount ?? 0);
        $remaining = $claim->isPartiallyPaid()
            ? max(0, (float) $claim->total_amount - $paid)
            : (float) $claim->total_amount;

        return number_format($remaining, 2, '.', '');
    }

    /**
     * @param  array{key: string, label: string, role: string, payment: bool}  $stage
     */
    private function notify(User $sender, User $recipient, ExpenseClaim $claim, array $stage): ?AppNotification
    {
        if ($recipient->is_active !== true) {
            return null;
        }

        $claim->loadMissing(['center', 'vendor', 'items']);
        if ($claim->center?->is_play_review && ! $recipient->is_play_review) {
            return null;
        }

        $since = $this->pendingSince($claim, $stage);
        $title = $stage['payment'] ? 'Payment Reminder' : 'Expense Approval Reminder';
        $body = implode("\n", [
            'Expense ID: '.$claim->claimNumber(),
            'Center: '.($claim->center?->name ?: '—'),
            'Payee: '.$claim->cardPayeeName(),
            'Description: '.$claim->tableDescription(),
            'Pending Amount: '.Money::inrIndian($this->pendingAmount($claim)),
            'Current Approval Stage: '.$stage['label'],
            'Reminder Sent By: '.$sender->name,
            'Pending Since: '.($since === null ? '—' : $this->durationLabel($since)),
        ]);
        $route = $this->routeFor($recipient, $claim);
        $type = $stage['payment'] ? 'expense_payment_reminder' : 'expense_approval_reminder';
        $dedupe = $type.':'.$claim->id.':'.$stage['key'].':'.$recipient->id.':'.now()->format('YmdHisv');
        $data = [
            'type' => $type,
            'expense_claim_id' => (string) $claim->id,
            'claim_no' => $claim->claimNumber(),
            'route' => $route,
            'web_route' => '/admin/expense-claims/'.$claim->id,
        ];

        $notification = AppNotification::query()->create([
            'user_id' => $recipient->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'dedupe_key' => $dedupe,
        ]);

        $data['app_notification_id'] = (string) $notification->id;
        $data['dedupe_key'] = $dedupe;
        $tokens = DeviceToken::query()->where('user_id', $recipient->id)->pluck('token')->all();
        $this->fcm->sendToTokens($tokens, [
            'title' => $title,
            'body' => $body,
        ], $data);

        return $notification;
    }

    private function routeFor(User $user, ExpenseClaim $claim): string
    {
        $id = $claim->id;
        $route = match (true) {
            $user->isFinanceTeam() => '/finance/expenses/'.$id,
            $user->isCenterManager() => '/manager/expenses/'.$id,
            $user->isProjectHead() => '/project-manager/expenses/'.$id,
            $user->isAdminOrDirector() || $user->isCenterCoordinator() => '/director/expenses/'.$id,
            default => '/expenses/'.$id,
        };

        return NotificationRoutes::mobile($route);
    }

    private function cooldownMinutes(): int
    {
        return max(1, (int) config('expenses.reminder_cooldown_minutes', 30));
    }

    private function durationLabel(CarbonInterface $since): string
    {
        $minutes = max(0, $since->diffInMinutes(now()));
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $mins = $minutes % 60;
        if ($days > 0) {
            return $days.' day'.($days === 1 ? '' : 's').($hours > 0 ? ' '.$hours.' hour'.($hours === 1 ? '' : 's') : '');
        }
        if ($hours > 0) {
            return $hours.' hour'.($hours === 1 ? '' : 's').($mins > 0 ? ' '.$mins.' minute'.($mins === 1 ? '' : 's') : '');
        }

        return max(1, $mins).' minute'.($mins === 1 ? '' : 's');
    }
}
