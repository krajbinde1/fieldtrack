<?php

namespace App\Services\Inspection;

use App\Models\Inspection;
use App\Models\InspectionAnswer;

final class InspectionCompletionService
{
    /**
     * @return array{total: int, completed: int, percentage: float, complete: bool, answered: int}
     */
    public function summarize(Inspection $inspection): array
    {
        $inspection->loadMissing(['answers.parameter', 'answers.evidence', 'version']);
        $groups = $inspection->answers
            ->filter(fn (InspectionAnswer $answer) => $answer->parameter?->enabled !== false)
            ->groupBy(fn (InspectionAnswer $answer) => (string) ($answer->parameter?->code ?: $answer->id));

        $total = (int) ($inspection->version?->parameters()->where('enabled', true)->count() ?: $groups->count());
        if ($total < 1) {
            $total = $groups->count();
        }

        $completed = 0;
        foreach ($groups as $units) {
            if ($units->every(fn (InspectionAnswer $answer) => $this->unitComplete($answer))) {
                $completed++;
            }
        }

        $complete = $total > 0 && $completed >= $total;
        $percentage = $total === 0 ? 0.0 : ($completed / $total) * 100;
        if (! $complete) {
            $percentage = min(99.99, floor($percentage * 100) / 100);
        } else {
            $percentage = 100.0;
        }

        return [
            'total' => $total,
            'completed' => $completed,
            'answered' => $completed,
            'percentage' => $percentage,
            'complete' => $complete,
        ];
    }

    public function unitComplete(InspectionAnswer $answer): bool
    {
        $answer->loadMissing(['parameter', 'evidence']);
        if ($answer->parameter?->enabled === false) {
            return true;
        }
        if ($answer->status === 'not_verified' || blank($answer->status)) {
            return false;
        }
        if (in_array($answer->status, ['not_applicable', 'not_yet_due'], true)) {
            return true;
        }
        if ($answer->parameter?->isDetails() && $answer->parameter->requires_yes_no !== true && ! in_array($answer->status, ['recorded', 'not_applicable'], true)) {
            return false;
        }
        if ($answer->parameter?->isMeasurable() && $answer->actual_value === null) {
            return false;
        }
        if (in_array($answer->status, ['no', 'non_compliant', 'partially_available'], true) && blank($answer->remarks_mr) && blank($answer->observation_mr)) {
            return false;
        }
        if (($answer->parameter?->evidence_requirement ?? '') === 'photo' && $answer->evidence->where('kind', 'photo')->isEmpty()) {
            return false;
        }

        return true;
    }
}
