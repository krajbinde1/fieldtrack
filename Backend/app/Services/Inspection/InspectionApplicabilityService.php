<?php

namespace App\Services\Inspection;

use App\Models\Center;
use App\Models\InspectionBatch;
use App\Models\InspectionParameter;
use App\Models\Scheme;
use Carbon\CarbonInterface;

final class InspectionApplicabilityService
{
    public function schemeEligibleForChecklistB(?Scheme $scheme): bool
    {
        if (! $scheme instanceof Scheme) {
            return false;
        }

        if (filled($scheme->scheme_version) && ! str_contains(strtolower((string) $scheme->scheme_version), '2.0')) {
            return false;
        }

        if ($scheme->commenced_on instanceof CarbonInterface && $scheme->commenced_on->lte('2025-03-31')) {
            return false;
        }

        return true;
    }

    /**
     * @return array{status: ?string, applicable: bool, inactive: bool, reason: string}
     */
    public function evaluate(
        InspectionParameter $parameter,
        Center $center,
        ?InspectionBatch $batch,
        bool $hasPreviousInspection,
        ?CarbonInterface $today = null,
    ): array {
        $today ??= now();

        if (! $parameter->enabled || $parameter->source_status === 'draft_sop_confirmation_pending') {
            return ['status' => null, 'applicable' => false, 'inactive' => true, 'reason' => 'inactive_unconfirmed'];
        }

        $rule = $parameter->applicability_rule;
        $centreStage = $center->centre_stage ?: 'pre_opening_inspection';
        $residential = in_array($center->residential_type, ['residential', 'hybrid'], true);
        $batchStage = $batch?->batch_stage ?: 'admission_enrollment';

        if ($rule === 'residential' && ! $residential) {
            return $this->auto('not_applicable', 'non_residential_centre');
        }

        if ($rule === 'ojt' && $batch instanceof InspectionBatch && $batch->has_ojt === false) {
            return $this->auto('not_applicable', 'course_without_ojt');
        }

        if ($rule === 'previous_inspection' && ! $hasPreviousInspection) {
            return $this->auto('not_applicable', 'no_previous_inspection');
        }

        if ($rule === 'centre_operational' && $centreStage === 'pre_opening_inspection') {
            return $this->auto('not_yet_due', 'centre_not_yet_operational');
        }

        if ($rule === 'training_started' && in_array($batchStage, ['admission_enrollment'], true) && $parameter->scope !== 'centre') {
            return $this->auto('not_yet_due', 'training_not_started');
        }

        if ($rule === 'assessment') {
            if ($batch?->assessment_due_on && $batch->assessment_due_on->gt($today)) {
                return $this->auto('not_yet_due', 'assessment_due_date_not_reached');
            }
            if (! $this->stageReached($batchStage, 'assessment_certification') && $batch?->assessment_due_on === null) {
                return ['status' => 'not_verified', 'applicable' => true, 'inactive' => false, 'reason' => 'assessment_due_date_unknown'];
            }
        }

        if ($rule === 'placement') {
            if ($batch?->placement_due_on && $batch->placement_due_on->gt($today)) {
                return $this->auto('not_yet_due', 'placement_due_date_not_reached');
            }
            if (! $this->stageReached($batchStage, 'placement_employment_verification') && $batch?->placement_due_on === null) {
                return ['status' => 'not_verified', 'applicable' => true, 'inactive' => false, 'reason' => 'placement_due_date_unknown'];
            }
        }

        if ($rule === 'post_placement') {
            if ($batch?->post_placement_due_on && $batch->post_placement_due_on->gt($today)) {
                return $this->auto('not_yet_due', 'post_placement_due_date_not_reached');
            }
            if (! $this->stageReached($batchStage, 'post_placement_tracking_retention') && $batch?->post_placement_due_on === null) {
                return ['status' => 'not_verified', 'applicable' => true, 'inactive' => false, 'reason' => 'post_placement_due_date_unknown'];
            }
        }

        if ($rule === 'ojt' && $batch instanceof InspectionBatch && $batch->has_ojt !== false && ! $this->stageReached($batchStage, 'on_the_job_training')) {
            return $this->auto('not_yet_due', 'ojt_stage_not_reached');
        }

        return ['status' => 'not_verified', 'applicable' => true, 'inactive' => false, 'reason' => 'requires_verification'];
    }

    public function stageReached(string $current, string $required): bool
    {
        $order = [
            'admission_enrollment',
            'ongoing_classroom_practical',
            'on_the_job_training',
            'assessment_certification',
            'placement_employment_verification',
            'post_placement_tracking_retention',
            'batch_completed',
        ];
        $currentIndex = array_search($current, $order, true);
        $requiredIndex = array_search($required, $order, true);

        return $currentIndex !== false && $requiredIndex !== false && $currentIndex >= $requiredIndex;
    }

    /**
     * @return array{status: string, applicable: bool, inactive: bool, reason: string}
     */
    private function auto(string $status, string $reason): array
    {
        return [
            'status' => $status,
            'applicable' => ! in_array($status, ['not_applicable', 'not_yet_due'], true),
            'inactive' => false,
            'reason' => $reason,
        ];
    }
}
