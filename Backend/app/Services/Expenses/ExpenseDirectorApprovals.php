<?php

namespace App\Services\Expenses;

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class ExpenseDirectorApprovals
{
    public function __construct(
        private readonly ExpenseApproverResolver $approvers,
    ) {}

    /**
     * @return list<int>
     */
    public function ensureSnapshot(ExpenseClaim $claim): array
    {
        $existing = $claim->required_director_user_ids;
        if (is_array($existing) && $existing !== []) {
            return array_values(array_map(intval(...), $existing));
        }

        $claim->loadMissing('center');
        $center = $claim->center;
        if ($center === null) {
            return [];
        }

        $ids = $this->approvers
            ->directors($center, (int) $claim->created_by_user_id)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        if ($ids !== []) {
            $claim->update(['required_director_user_ids' => $ids]);
            $claim->refresh();
        }

        return $ids;
    }

    /**
     * Idempotent repair when a stored snapshot is missing directors who were already assigned to the center.
     *
     * @return list<int>
     */
    public function repairSnapshotFromCenter(ExpenseClaim $claim): array
    {
        $current = $this->directorsAssignedToCenter($claim);
        $existing = is_array($claim->required_director_user_ids)
            ? array_values(array_map(intval(...), $claim->required_director_user_ids))
            : [];

        if ($current === []) {
            return $existing;
        }

        $merged = $existing === []
            ? $current
            : array_values(array_unique([...$existing, ...$current]));

        if ($merged !== $existing) {
            $claim->update(['required_director_user_ids' => $merged]);
            $claim->refresh();
        }

        return $merged;
    }

    /**
     * @return list<int>
     */
    public function requiredDirectorIds(ExpenseClaim $claim): array
    {
        $stored = $claim->required_director_user_ids;
        if (is_array($stored) && $stored !== []) {
            return array_values(array_map(intval(...), $stored));
        }

        if ($claim->status === ExpenseClaimStatus::PendingDirector) {
            return $this->ensureSnapshot($claim);
        }

        return $this->directorsAssignedToCenter($claim);
    }

    /**
     * Directors currently assigned to the center (used when legacy claims never stored a snapshot).
     *
     * @return list<int>
     */
    public function directorsAssignedToCenter(ExpenseClaim $claim): array
    {
        $claim->loadMissing('center');
        $center = $claim->center;
        if ($center === null) {
            return [];
        }

        return $this->approvers
            ->directors($center, (int) $claim->created_by_user_id)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function requiredCount(ExpenseClaim $claim): int
    {
        $ids = $this->requiredDirectorIds($claim);
        if ($ids !== []) {
            return count($ids);
        }

        $assigned = $this->directorsAssignedToCenter($claim);

        return max(1, count($assigned));
    }

    public function rejection(ExpenseClaim $claim): ?ExpenseApproval
    {
        return $claim->approvals
            ->first(fn (ExpenseApproval $row): bool => (int) $row->level === 3 && $row->action === 'rejected')
            ?? $claim->approvals()
                ->where('level', 3)
                ->where('action', 'rejected')
                ->orderBy('id')
                ->first();
    }

    public function approvedCount(ExpenseClaim $claim): int
    {
        $required = $this->requiredDirectorIds($claim);
        $query = $claim->approvals()->where('level', 3)->where('action', 'approved');
        if ($required !== []) {
            $query->whereIn('user_id', $required);
        }

        return (int) $query->count();
    }

    public function allApproved(ExpenseClaim $claim): bool
    {
        if ($this->rejection($claim) instanceof ExpenseApproval) {
            return false;
        }

        $required = $this->requiredDirectorIds($claim);
        $requiredCount = count($required) > 0 ? count($required) : max(1, count($this->directorsAssignedToCenter($claim)));

        return $this->approvedCount($claim) >= $requiredCount;
    }

    public function stageOpen(ExpenseClaim $claim): bool
    {
        if ($this->rejection($claim) instanceof ExpenseApproval) {
            return false;
        }

        if (! $this->allApproved($claim)) {
            if ($claim->status === ExpenseClaimStatus::PendingDirector) {
                return true;
            }

            return $this->allowsDirectorActionWhileApproved($claim);
        }

        return false;
    }

    public function allowsDirectorActionWhileApproved(ExpenseClaim $claim): bool
    {
        if ($claim->status !== ExpenseClaimStatus::Approved) {
            return false;
        }

        if ($claim->payment_status === ExpensePaymentStatus::Paid
            || $claim->payment_status === ExpensePaymentStatus::SettledViaWallet) {
            return false;
        }

        return $this->requiredCount($claim) > 1 || $this->pendingDirectors($claim)->isNotEmpty();
    }

    public function progressLabel(ExpenseClaim $claim): string
    {
        $required = $this->requiredCount($claim);
        $approved = min($this->approvedCount($claim), $required);

        return $approved.'/'.$required;
    }

    public function userDecision(ExpenseClaim $claim, User $user): ?ExpenseApproval
    {
        return $claim->approvals()->where('level', 3)->where('user_id', $user->id)->first();
    }

    public function userCanDecide(User $user, ExpenseClaim $claim): bool
    {
        if (! $user->isDirector() || (int) $claim->created_by_user_id === (int) $user->id) {
            return false;
        }

        if (! $this->stageOpen($claim)) {
            return false;
        }

        $required = $this->requiredDirectorIds($claim);
        if ($required === [] || ! in_array((int) $user->id, $required, true)) {
            return false;
        }

        return $this->userDecision($claim, $user) === null;
    }

    public function paymentReady(ExpenseClaim $claim): bool
    {
        if ($this->rejection($claim) instanceof ExpenseApproval) {
            return false;
        }

        return $this->allApproved($claim);
    }

    /**
     * @return list<string>
     */
    public function pendingDirectorNames(ExpenseClaim $claim): array
    {
        return $this->pendingDirectors($claim)
            ->map(fn (User $user): string => $user->name)
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, User>
     */
    public function pendingDirectors(ExpenseClaim $claim): Collection
    {
        return collect($this->directorParticipants($claim))
            ->filter(fn (array $row): bool => $row['status'] === 'pending')
            ->map(fn (array $row): User => $row['user']);
    }

    /**
     * @return list<array{user_id: int, name: string, status: string, status_label: string, color: string, acted_at: ?string, date: ?string, time: ?string, remarks: ?string}>
     */
    public function directorParticipants(ExpenseClaim $claim): array
    {
        $claim->loadMissing(['approvals', 'center']);
        $ids = $this->requiredDirectorIds($claim);

        $users = User::query()->whereIn('id', $ids === [] ? [-1] : $ids)->orderBy('id')->get()->keyBy('id');
        $rows = [];
        foreach ($ids as $id) {
            $user = $users->get($id);
            if (! $user instanceof User) {
                continue;
            }
            $decision = $claim->approvals->first(
                fn (ExpenseApproval $row): bool => (int) $row->level === 3 && (int) $row->user_id === $id,
            );
            if ($decision instanceof ExpenseApproval && $decision->action === 'rejected') {
                $rows[] = $this->participantRow($user, $decision, 'rejected', 'Rejected', 'red');
            } elseif ($decision instanceof ExpenseApproval && $decision->action === 'approved') {
                $rows[] = $this->participantRow($user, $decision, 'completed', 'Approved', 'green');
            } else {
                $rows[] = [
                    'user_id' => (int) $user->id,
                    'name' => $user->name,
                    'status' => 'pending',
                    'status_label' => 'Pending',
                    'color' => 'orange',
                    'acted_at' => null,
                    'date' => null,
                    'time' => null,
                    'remarks' => null,
                    'user' => $user,
                ];
            }
        }

        return $rows;
    }

    public function applyDirectorPendingScope(Builder $query, User $director): Builder
    {
        $userId = (int) $director->id;

        return $query
            ->where(function (Builder $status): void {
                $status->where('status', ExpenseClaimStatus::PendingDirector->value)
                    ->orWhere(function (Builder $premature): void {
                        $premature->where('status', ExpenseClaimStatus::Approved->value)
                            ->where('payment_status', ExpensePaymentStatus::Unpaid->value);
                    });
            })
            ->where('created_by_user_id', '!=', $userId)
            ->whereDoesntHave('approvals', fn (Builder $approvals): Builder => $approvals
                ->where('level', 3)
                ->where('user_id', $userId))
            ->whereDoesntHave('approvals', fn (Builder $approvals): Builder => $approvals
                ->where('level', 3)
                ->where('action', 'rejected'))
            ->where(function (Builder $inner) use ($userId): void {
                $inner->whereJsonContains('required_director_user_ids', $userId)
                    ->orWhere(function (Builder $legacy) use ($userId): void {
                        $legacy->whereNull('required_director_user_ids')
                            ->whereHas('center.directors', fn (Builder $directors): Builder => $directors->where('users.id', $userId));
                    });
            });
    }

    /**
     * @return array{user_id: int, name: string, status: string, status_label: string, color: string, acted_at: ?string, date: ?string, time: ?string, remarks: ?string, user: User}
     */
    private function participantRow(User $user, ExpenseApproval $decision, string $status, string $label, string $color): array
    {
        $at = $decision->created_at;

        return [
            'user_id' => (int) $user->id,
            'name' => $user->name,
            'status' => $status,
            'status_label' => $label,
            'color' => $color,
            'acted_at' => $at?->format('Y-m-d H:i:s'),
            'date' => $at?->format('d M Y'),
            'time' => $at?->format('h:i A'),
            'remarks' => filled($decision->remarks) ? $decision->remarks : null,
            'user' => $user,
        ];
    }
}