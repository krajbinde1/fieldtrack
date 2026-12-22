<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Services\OrganizationAccessService;

class ProjectFinancialOverviewService
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly CenterFinancialOverviewService $centers,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(User $actor, int $schemeId, ?string $period, ?string $from, ?string $to): array
    {
        abort_unless(
            $this->access->schemeQuery($actor)->whereKey($schemeId)->exists(),
            403,
        );

        $centerIds = $this->access->centerQuery($actor)
            ->where('scheme_id', $schemeId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $totals = [
            'scheme_id' => $schemeId,
            'center_count' => count($centerIds),
            'total_income' => 0.0,
            'total_expenses' => 0.0,
            'asset_expenses' => 0.0,
            'operating_expenses' => 0.0,
            'net_profit_loss' => 0.0,
            'profit_loss_margin' => null,
            'outstanding_payments' => 0.0,
        ];

        $periodLabel = null;
        $fromLabel = null;
        $toLabel = null;

        foreach ($centerIds as $centerId) {
            $row = $this->centers->overview($actor, $centerId, $period, $from, $to);
            $periodLabel ??= $row['period'] ?? null;
            $fromLabel ??= $row['from'] ?? null;
            $toLabel ??= $row['to'] ?? null;
            $totals['total_income'] += (float) $row['total_income'];
            $totals['total_expenses'] += (float) $row['total_expenses'];
            $totals['asset_expenses'] += (float) $row['asset_expenses'];
            $totals['operating_expenses'] += (float) $row['operating_expenses'];
            $totals['outstanding_payments'] += (float) $row['outstanding_payments'];
        }

        $totals['total_income'] = round($totals['total_income'], 2);
        $totals['total_expenses'] = round($totals['total_expenses'], 2);
        $totals['asset_expenses'] = round($totals['asset_expenses'], 2);
        $totals['operating_expenses'] = round($totals['operating_expenses'], 2);
        $totals['outstanding_payments'] = round($totals['outstanding_payments'], 2);
        $net = round($totals['total_income'] - $totals['total_expenses'], 2);
        $totals['net_profit_loss'] = $net;
        $totals['profit_loss_margin'] = $totals['total_income'] > 0
            ? round(($net / $totals['total_income']) * 100, 2)
            : null;
        $totals['is_profit'] = $net > 0;
        $totals['is_loss'] = $net < 0;
        $totals['is_break_even'] = abs($net) < 0.005;
        $totals['period'] = $periodLabel;
        $totals['from'] = $fromLabel;
        $totals['to'] = $toLabel;

        return $totals;
    }
}