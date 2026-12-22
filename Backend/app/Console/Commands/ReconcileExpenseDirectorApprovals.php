<?php

namespace App\Console\Commands;

use App\Models\ExpenseClaim;
use App\Services\Expenses\ExpenseDirectorApprovalReconciler;
use Illuminate\Console\Command;

class ReconcileExpenseDirectorApprovals extends Command
{
    protected $signature = 'expenses:reconcile-director-approvals {--apply : Persist corrections for affected unpaid claims}';

    protected $description = 'Report (and optionally fix) expenses that advanced past director approval before every required director decided';

    public function handle(ExpenseDirectorApprovalReconciler $reconciler): int
    {
        $rows = $reconciler->findAffectedClaims();
        if ($rows->isEmpty()) {
            $this->info('No affected unpaid expense claims found.');

            return self::SUCCESS;
        }

        $this->table(
            [
                'id',
                'center',
                'amount',
                'status',
                'progress',
                'required_directors',
                'approved_directors',
                'pending_directors',
                'proposed_status',
                'payment_status',
                'action',
            ],
            $rows->map(fn (array $row): array => [
                $row['id'],
                $row['center_name'],
                $row['amount'],
                $row['status'],
                $row['progress'],
                implode(', ', $row['required_directors']),
                implode(', ', $row['approved_directors']),
                implode(', ', $row['pending_directors']),
                $row['proposed_status'],
                $row['payment_status'],
                $row['action'],
            ])->all(),
        );

        if (! $this->option('apply')) {
            $this->warn('Dry run only. Re-run with --apply to refresh snapshots and reopen prematurely approved claims.');

            return self::SUCCESS;
        }

        foreach ($rows as $row) {
            $claim = ExpenseClaim::query()->find($row['id']);
            if ($claim === null) {
                continue;
            }
            $reconciler->apply($claim);
            $this->line('Applied claim #'.$claim->id);
        }

        $this->info('Reconciliation applied to '.$rows->count().' claim(s).');

        return self::SUCCESS;
    }
}