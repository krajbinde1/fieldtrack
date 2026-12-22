<?php

namespace App\Services\Notifications;

use App\Models\AppNotification;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use App\Support\NotificationRoutes;

final class ExpenseApprovalAlertService
{
    public const ACTIONABLE_TYPES = [
        'expense_pending_level_1',
        'expense_pending_level_2',
        'expense_pending_level_3',
    ];

    public function __construct(
        private readonly ExpenseClaimService $claims,
    ) {}

    public function supportsType(string $type): bool
    {
        return in_array($type, self::ACTIONABLE_TYPES, true);
    }

    /**
     * @return array{eligible: bool, data: array<string, mixed>|null}
     */
    public function resolve(User $user, AppNotification $notification): array
    {
        if (! $this->supportsType($notification->type)) {
            abort(404);
        }

        abort_unless((int) $notification->user_id === (int) $user->id, 403);
        abort_if($notification->dismissed_at !== null, 404);

        $payload = $notification->data ?? [];
        $claimId = (int) ($payload['expense_claim_id'] ?? 0);
        if ($claimId < 1) {
            return ['eligible' => false, 'data' => null];
        }

        $claim = ExpenseClaim::query()
            ->with($this->claims->relations())
            ->find($claimId);

        if ($claim === null || ! $this->claims->canDecide($user, $claim)) {
            return ['eligible' => false, 'data' => null];
        }

        $route = (string) ($payload['route'] ?? '');
        if ($route === '' && isset($payload['web_route'])) {
            $route = NotificationRoutes::mobile((string) $payload['web_route']);
        }
        if ($route === '') {
            $route = match ($notification->type) {
                'expense_pending_level_1' => '/manager/expenses/'.$claim->id,
                default => '/director/expenses/'.$claim->id,
            };
        }

        $presented = $this->claims->present($claim);

        return [
            'eligible' => true,
            'data' => [
                'notification_id' => $notification->id,
                'dedupe_key' => $notification->dedupe_key,
                'type' => $notification->type,
                'route' => $route,
                'claim_id' => $claim->id,
                'claim_number' => $presented['claim_number'],
                'total_amount' => $presented['total_amount'],
                'requested_by' => $presented['employee_name'],
                'employee_designation' => $presented['employee_designation'],
                'center_name' => $presented['center_name'],
                'expense_category' => $this->categoryLabel($presented),
                'payment_type' => $presented['payment_type_label'],
                'submitted_at' => $presented['submitted_at'],
                'approval_stage' => $presented['pending_approval'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $presented
     */
    private function categoryLabel(array $presented): string
    {
        $items = $presented['items'] ?? [];
        if (! is_array($items)) {
            return 'Expense';
        }

        $labels = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $label = trim((string) ($item['type_label'] ?? ''));
            if ($label !== '' && ! in_array($label, $labels, true)) {
                $labels[] = $label;
            }
        }

        if ($labels !== []) {
            return implode(', ', $labels);
        }

        $fallback = trim((string) ($presented['expense_classification_label'] ?? ''));

        return $fallback !== '' ? $fallback : 'Expense';
    }
}