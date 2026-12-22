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
            ['id', 'claim_number', 'status', 'progress', 'action', 'pending_directors'],
            $rows->map(fn (array $row): array => [
                $row['id'],
                $row['claim_number'],
                $row['status'],
                $row['progress'],
                $row['action'],
                implode(', ', $row['pending_directors']),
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