<?php

namespace App\Services\Inspection;

use App\Models\Inspection;
use App\Models\InspectionAnswer;
use App\Models\InspectionScoreSnapshot;
use Illuminate\Support\Collection;

final class InspectionScoringService
{
    /**
     * @param  Collection<int, InspectionAnswer>  $answers
     * @return array<string, mixed>
     */
    public function scoreAnswers(Collection $answers, int $inactiveCount = 0): array
    {
        $counts = [
            'compliant' => 0,
            'non_compliant' => 0,
            'not_applicable' => 0,
            'not_yet_due' => 0,
            'not_verified' => 0,
        ];

        foreach ($answers as $answer) {
            $answer->loadMissing('parameter');
            if ($answer->parameter?->scoring_hold || in_array($answer->status, ['recorded'], true)) {
                continue;
            }
            $status = $answer->status;
            $negative = (bool) $answer->parameter?->negative_question;
            if (in_array($status, ['yes', 'compliant', 'pass'], true)) {
                $negative ? $counts['non_compliant']++ : $counts['compliant']++;
            } elseif (in_array($status, ['no', 'non_compliant', 'fail'], true)) {
                $negative ? $counts['compliant']++ : $counts['non_compliant']++;
            } elseif ($status === 'partially_available') {
                $counts['non_compliant']++;
            } elseif (isset($counts[$status])) {
                $counts[$status]++;
            }
        }

        $applicable = $counts['compliant'] + $counts['non_compliant'];
        $scorable = $applicable > 0;
        $percentage = $scorable ? round(($counts['compliant'] / $applicable) * 100, 2) : null;

        return [
            'applicable_count' => $applicable,
            'compliant_count' => $counts['compliant'],
            'non_compliant_count' => $counts['non_compliant'],
            'not_applicable_count' => $counts['not_applicable'],
            'not_yet_due_count' => $counts['not_yet_due'],
            'not_verified_count' => $counts['not_verified'],
            'inactive_count' => $inactiveCount,
            'compliance_percentage' => $percentage,
            'scorable' => $scorable,
            'display' => $counts['not_verified'] > 0
                ? 'Verification Pending'
                : ($scorable ? $percentage.'%' : 'Not Scorable'),
            'calculation' => [
                'formula' => 'Compliant Applicable Parameters / Total Applicable Parameters × 100',
                'numerator' => $counts['compliant'],
                'denominator' => $applicable,
                'excluded' => ['not_applicable', 'not_yet_due'],
                'note' => 'DDU-GKY 2.0 Maharashtra Compliance. This compliance percentage is calculated by SkillNexus for monitoring purposes and is not an official government-issued grade.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function scoreInspection(Inspection $inspection): array
    {
        $inspection->loadMissing(['answers.parameter.section', 'answers.batch']);
        $answers = $inspection->answers;
        $inactive = 0;

        $common = $answers->filter(fn (InspectionAnswer $answer) => $answer->inspection_batch_id === null);
        $commonScore = $this->scoreAnswers($common, $inactive);

        $sections = [];
        foreach ($answers->groupBy(fn (InspectionAnswer $answer) => $answer->parameter?->section?->name_mr ?: $answer->parameter?->section?->name_en ?: 'Section') as $sectionName => $sectionAnswers) {
            $sections[] = [
                'section' => (string) $sectionName,
                'score' => $this->scoreAnswers($sectionAnswers),
            ];
        }

        $batchScores = [];
        foreach ($answers->whereNotNull('inspection_batch_id')->groupBy('inspection_batch_id') as $batchId => $batchAnswers) {
            $batch = $batchAnswers->first()?->batch;
            $stageScores = [];
            foreach ($batchAnswers->groupBy(fn (InspectionAnswer $answer) => $answer->parameter?->applicability_rule ?: 'always') as $rule => $ruleAnswers) {
                $stageScores[$rule] = $this->scoreAnswers($ruleAnswers);
            }
            $batchScores[] = [
                'batch_id' => (int) $batchId,
                'batch_name' => $batch?->name,
                'trade_name' => $batch?->trade_name,
                'batch_stage' => $batch?->batch_stage,
                'score' => $this->scoreAnswers($batchAnswers),
                'stage_scores' => $stageScores,
            ];
        }

        $overallUnits = $answers->filter(function (InspectionAnswer $answer) {
            $answer->loadMissing('parameter');
            if ($answer->parameter?->scoring_hold || $answer->status === 'recorded') {
                return false;
            }

            return in_array($answer->status, ['compliant', 'non_compliant', 'yes', 'no', 'partially_available', 'pass', 'fail'], true);
        });
        $overall = $this->scoreAnswers($answers, $inactive);
        $overall['applicable_count'] = $overallUnits->count();
        $overall['compliant_count'] = $overallUnits->filter(function (InspectionAnswer $answer) {
            $negative = (bool) $answer->parameter?->negative_question;
            $yes = in_array($answer->status, ['compliant', 'yes', 'pass'], true);
            $no = in_array($answer->status, ['non_compliant', 'no', 'fail'], true);

            return $negative ? $no : $yes;
        })->count();
        $overall['non_compliant_count'] = $overallUnits->filter(function (InspectionAnswer $answer) {
            $negative = (bool) $answer->parameter?->negative_question;
            $yes = in_array($answer->status, ['compliant', 'yes', 'pass'], true);
            $no = in_array($answer->status, ['non_compliant', 'no', 'fail', 'partially_available'], true);

            return $negative ? $yes : $no;
        })->count();
        $mandatory = $answers->filter(fn (InspectionAnswer $answer) => (bool) $answer->parameter?->mandatory_readiness && ! in_array($answer->status, ['not_applicable', 'not_yet_due'], true));
        $mandatoryPassed = $mandatory->filter(fn (InspectionAnswer $answer) => in_array($answer->status, ['compliant', 'yes'], true))->count();
        $overall['mandatory_total'] = $mandatory->unique(fn (InspectionAnswer $answer) => $answer->parameter?->code)->count();
        $overall['mandatory_passed'] = $mandatory->filter(fn (InspectionAnswer $answer) => in_array($answer->status, ['compliant', 'yes'], true))->unique(fn (InspectionAnswer $answer) => $answer->parameter?->code)->count();
        $overall['mandatory_failed'] = $overall['mandatory_total'] - $overall['mandatory_passed'];
        $overall['readiness_status'] = $overall['mandatory_total'] > 0 && $overall['mandatory_failed'] > 0 ? 'NOT READY' : ($overall['mandatory_total'] > 0 ? 'READY FOR INTERNAL REVIEW' : null);
        unset($mandatoryPassed);
        if ($overall['applicable_count'] > 0) {
            $overall['compliance_percentage'] = round(($overall['compliant_count'] / $overall['applicable_count']) * 100, 2);
            $overall['scorable'] = true;
            $overall['display'] = $overall['not_verified_count'] > 0 ? 'Verification Pending' : $overall['compliance_percentage'].'%';
        }

        return [
            'common' => $commonScore,
            'batches' => $batchScores,
            'sections' => $sections,
            'overall' => $overall,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function frozenScores(Inspection $inspection): array
    {
        $inspection->loadMissing(['scores', 'answers.parameter.section', 'answers.batch']);
        $overall = $inspection->scores->firstWhere('score_scope', 'overall_centre');
        $common = $inspection->scores->firstWhere('score_scope', 'common_centre');
        if (! $overall instanceof InspectionScoreSnapshot) {
            return $this->scoreInspection($inspection);
        }

        $live = $this->scoreInspection($inspection);
        $sections = [];
        foreach ($inspection->scores->where('score_scope', 'section') as $snapshot) {
            $sections[] = [
                'section' => (string) ($snapshot->stage_code ?: 'Section'),
                'score' => $this->snapshotScore($snapshot),
            ];
        }
        if ($sections === []) {
            $sections = $live['sections'] ?? [];
        }

        $batches = [];
        foreach ($inspection->scores->where('score_scope', 'batch') as $snapshot) {
            $batch = $inspection->answers->firstWhere('inspection_batch_id', $snapshot->inspection_batch_id)?->batch;
            $stageScores = [];
            foreach ($inspection->scores->where('score_scope', 'batch_stage')->where('inspection_batch_id', $snapshot->inspection_batch_id) as $stage) {
                $stageScores[(string) $stage->stage_code] = $this->snapshotScore($stage);
            }
            $batches[] = [
                'batch_id' => (int) $snapshot->inspection_batch_id,
                'batch_name' => $batch?->name,
                'trade_name' => $batch?->trade_name,
                'batch_stage' => $snapshot->stage_code ?: $batch?->batch_stage,
                'score' => $this->snapshotScore($snapshot),
                'stage_scores' => $stageScores,
            ];
        }

        return [
            'common' => $common instanceof InspectionScoreSnapshot ? $this->snapshotScore($common) : $this->scoreAnswers(collect()),
            'batches' => $batches,
            'sections' => $sections,
            'overall' => $this->snapshotScore($overall),
            'frozen' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotScore(InspectionScoreSnapshot $snapshot): array
    {
        if (is_array($snapshot->payload) && $snapshot->payload !== []) {
            return $snapshot->payload;
        }

        $scorable = (bool) $snapshot->scorable;
        $percentage = $snapshot->compliance_percentage;

        return [
            'applicable_count' => (int) $snapshot->applicable_count,
            'compliant_count' => (int) $snapshot->compliant_count,
            'non_compliant_count' => (int) $snapshot->non_compliant_count,
            'not_applicable_count' => (int) $snapshot->not_applicable_count,
            'not_yet_due_count' => (int) $snapshot->not_yet_due_count,
            'not_verified_count' => (int) $snapshot->not_verified_count,
            'inactive_count' => (int) $snapshot->inactive_count,
            'compliance_percentage' => $percentage,
            'scorable' => $scorable,
            'display' => $scorable ? $percentage.'%' : 'Not Scorable',
            'calculation' => $snapshot->calculation ?? [],
        ];
    }

    public function persistSnapshots(Inspection $inspection): array
    {
        $scores = $this->scoreInspection($inspection);
        $now = now();

        InspectionScoreSnapshot::query()->where('inspection_id', $inspection->id)->delete();

        $this->store($inspection, 'common_centre', null, $inspection->center?->centre_stage, $scores['common'], $now);
        foreach ($scores['sections'] ?? [] as $sectionScore) {
            $this->store($inspection, 'section', null, (string) $sectionScore['section'], $sectionScore['score'], $now);
        }
        foreach ($scores['batches'] as $batchScore) {
            $this->store($inspection, 'batch', $batchScore['batch_id'], $batchScore['batch_stage'], $batchScore['score'], $now);
            foreach ($batchScore['stage_scores'] as $rule => $stageScore) {
                $this->store($inspection, 'batch_stage', $batchScore['batch_id'], (string) $rule, $stageScore, $now);
            }
        }
        $this->store($inspection, 'overall_centre', null, $inspection->center?->centre_stage, $scores['overall'], $now);

        return $scores;
    }

    /**
     * @param  array<string, mixed>  $score
     */
    private function store(Inspection $inspection, string $scope, ?int $batchId, ?string $stage, array $score, $now): void
    {
        InspectionScoreSnapshot::query()->create([
            'inspection_id' => $inspection->id,
            'score_scope' => $scope,
            'inspection_batch_id' => $batchId,
            'stage_code' => $stage,
            'applicable_count' => $score['applicable_count'],
            'compliant_count' => $score['compliant_count'],
            'non_compliant_count' => $score['non_compliant_count'],
            'not_applicable_count' => $score['not_applicable_count'],
            'not_yet_due_count' => $score['not_yet_due_count'],
            'not_verified_count' => $score['not_verified_count'],
            'inactive_count' => $score['inactive_count'],
            'compliance_percentage' => $score['compliance_percentage'],
            'scorable' => $score['scorable'],
            'calculation' => $score['calculation'],
            'payload' => $score,
            'captured_at' => $now,
        ]);
    }
}
