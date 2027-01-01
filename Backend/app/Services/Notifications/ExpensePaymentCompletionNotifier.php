<?php

namespace App\Services\Notifications;

use App\Models\AppNotification;
use App\Models\DeviceToken;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Enums\ExpenseClaimStatus;
use App\Services\Expenses\ExpenseApproverResolver;
use App\Services\Expenses\ExpenseClaimService;
use App\Support\ExpensePaymentReference;
use App\Support\Money;
use App\Support\NotificationRoutes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ExpensePaymentCompletionNotifier
{
    public function __construct(
        private readonly ExpenseApproverResolver $approvers,
        private readonly FcmHttpClient $fcm = new FcmHttpClient,
    ) {}

    public function notify(User $payer, ExpenseClaim $claim): void
    {
        $claim = $claim->fresh($this->claims()->relations()) ?? $claim;
        if (! $this->isSuccessfulPayment($claim)) {
            return;
        }

        $snapshot = $this->snapshot($payer, $claim);
        $recipients = $this->recipients($claim);

        foreach ($recipients as $recipient) {
            try {
                $this->deliver($recipient, $claim, $snapshot);
            } catch (Throwable $exception) {
                Log::warning('Payment completion notification failed.', [
                    'expense_claim_id' => $claim->id,
                    'user_id' => $recipient->id,
                    'reason' => $exception->getMessage(),
                ]);
            }
        }
    }

    private function isSuccessfulPayment(ExpenseClaim $claim): bool
    {
        if ($claim->status === ExpenseClaimStatus::Rejected) {
            return false;
        }

        return $claim->isFullyPaid() || $claim->isPartiallyPaid();
    }

    /**
     * @return Collection<int, User>
     */
    private function recipients(ExpenseClaim $claim): Collection
    {
        $claim->loadMissing(['center', 'createdBy', 'approvals.user']);
        $users = collect();

        if ($claim->createdBy instanceof User) {
            $users->push($claim->createdBy);
        }

        $center = $claim->center;
        $claimantId = (int) $claim->created_by_user_id;
        if ($center !== null) {
            $users = $users
                ->merge($this->approvers->managers($center, $claimantId))
                ->merge($this->approvers->coordinators($center, $claimantId))
                ->merge($this->relevantDirectors($claim));
        }

        foreach ($claim->approvals as $approval) {
            if ($approval->action !== 'approved') {
                continue;
            }
            if ($approval->user instanceof User) {
                $users->push($approval->user);
            }
        }

        return $users
            ->filter(fn (mixed $user): bool => $user instanceof User && $user->is_active === true)
            ->unique('id')
            ->filter(fn (User $user): bool => $this->canViewPayment($user, $claim))
            ->values();
    }

    /**
     * @return Collection<int, User>
     */
    private function relevantDirectors(ExpenseClaim $claim): Collection
    {
        $center = $claim->center;
        if ($center === null) {
            return collect();
        }

        $assigned = $this->approvers->directors($center, (int) $claim->created_by_user_id);
        $snapshotIds = is_array($claim->required_director_user_ids)
            ? array_values(array_map(intval(...), $claim->required_director_user_ids))
            : [];

        if ($snapshotIds === []) {
            return $assigned;
        }

        $snapshot = User::query()
            ->whereIn('id', $snapshotIds)
            ->where('is_active', true)
            ->get();

        return $assigned->merge($snapshot)->unique('id')->values();
    }

    private function canViewPayment(User $user, ExpenseClaim $claim): bool
    {
        try {
            $this->claims()->assertCanView($user, $claim);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, string>
     */
    private function snapshot(User $payer, ExpenseClaim $claim): array
    {
        $claim->loadMissing(['center', 'vendor', 'payment', 'walletTransaction', 'items']);
        $payment = $claim->payment;
        $wallet = $claim->wasSettledFromWallet();
        $paidAmount = $payment !== null
            ? (float) $payment->amount
            : (float) $claim->total_amount;
        $remaining = max(0, round((float) $claim->total_amount - $paidAmount, 2));
        $partial = $claim->isPartiallyPaid() || $remaining > 0.009;
        $paidAt = $payment?->paid_at
            ?? $claim->wallet_settled_at
            ?? $claim->actual_paid_date
            ?? now();
        $mode = $wallet
            ? 'Center Wallet'
            : ExpenseClaimService::paymentModeLabel((string) ($payment?->payment_mode ?? ''));
        $status = $partial
            ? 'Partially Paid'
            : ($wallet ? 'Paid' : $claim->paymentBadgeLabel());
        $transactionKey = $payment !== null
            ? 'payment:'.$payment->id
            : 'wallet:'.(int) ($claim->wallet_transaction_id ?? $claim->id);

        return [
            'type' => $partial ? 'expense_partial_payment_completed' : 'expense_payment_completed',
            'title' => $partial ? 'Partial Payment Completed' : 'Payment Completed',
            'transaction_key' => $transactionKey,
            'pay_id' => ExpensePaymentReference::forLedger($payment, $claim),
            'expense_id' => $claim->claimNumber(),
            'center_name' => (string) ($claim->center?->name ?: '—'),
            'payee_name' => $claim->cardPayeeName(),
            'description' => $claim->tableDescription(),
            'payment_amount' => Money::inrIndian($paidAmount),
            'remaining_amount' => Money::inrIndian($remaining),
            'payment_type' => $wallet ? 'Center Wallet / Petty Cash' : 'Vendor Payment',
            'payment_datetime' => $paidAt->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'payment_mode' => $mode,
            'payment_status' => $status,
            'paid_by' => trim((string) ($payment?->paid_by_name ?: $payer->name)) ?: 'Finance Team',
            'partial' => $partial ? '1' : '0',
        ];
    }

    /**
     * @param  array<string, string>  $snapshot
     */
    private function deliver(User $user, ExpenseClaim $claim, array $snapshot): void
    {
        $claim->loadMissing('center');
        if ($claim->center?->is_play_review && ! $user->is_play_review) {
            return;
        }

        $route = $this->routeFor($user, $claim);
        $body = $this->body($snapshot);
        $dedupe = $snapshot['type'].':'.$snapshot['transaction_key'].':'.$user->id;
        $data = [
            'type' => $snapshot['type'],
            'expense_claim_id' => (string) $claim->id,
            'claim_no' => $snapshot['expense_id'],
            'pay_id' => $snapshot['pay_id'],
            'route' => $route,
            'payment_status' => $snapshot['payment_status'],
        ];

        $notification = AppNotification::query()->firstOrCreate(
            ['dedupe_key' => $dedupe],
            [
                'user_id' => $user->id,
                'type' => $snapshot['type'],
                'title' => $snapshot['title'],
                'body' => $body,
                'data' => $data,
            ],
        );

        if (! $notification->wasRecentlyCreated) {
            return;
        }

        $data['app_notification_id'] = (string) $notification->id;
        $data['dedupe_key'] = $dedupe;
        $tokens = DeviceToken::query()->where('user_id', $user->id)->pluck('token')->all();
        $this->fcm->sendToTokens($tokens, [
            'title' => $snapshot['title'],
            'body' => $body,
        ], $data);
    }

    /**
     * @param  array<string, string>  $snapshot
     */
    private function body(array $snapshot): string
    {
        $lines = [
            'Pay ID: '.$snapshot['pay_id'],
            'Expense ID: '.$snapshot['expense_id'],
            'Center: '.$snapshot['center_name'],
            'Payee: '.$snapshot['payee_name'],
            'Description: '.$snapshot['description'],
            'Payment Amount: '.$snapshot['payment_amount'],
        ];
        if ($snapshot['partial'] === '1') {
            $lines[] = 'Remaining Payable: '.$snapshot['remaining_amount'];
        }
        $lines[] = 'Payment Type: '.$snapshot['payment_type'];
        $lines[] = 'Payment Date and Time: '.$snapshot['payment_datetime'];
        $lines[] = 'Payment Mode: '.$snapshot['payment_mode'];
        $lines[] = 'Payment Status: '.$snapshot['payment_status'];
        $lines[] = 'Paid By: '.$snapshot['paid_by'];

        return implode("\n", $lines);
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

    private function claims(): ExpenseClaimService
    {
        return app(ExpenseClaimService::class);
    }
}
