<?php

namespace App\Services\Inspection;

use App\Support\Inspection\InspectionCatalog;
use App\Models\Center;
use App\Models\InspectionBatch;
use App\Models\InspectionParameter;
use App\Models\Scheme;
use Carbon\CarbonInterface;

final class InspectionApplicabilityService
{
    public const DDUGKY_2_SCHEME_VERSION = 'DDU-GKY 2.0';

    public function schemeEligibleForChecklistB(?Scheme $scheme): bool
    {
        return $this->schemeEligibleForDdugkyInspection($scheme);
    }

    public function schemeEligibleForDdugkyInspection(?Scheme $scheme): bool
    {
        if (! $scheme instanceof Scheme) {
            return false;
        }

        $version = trim((string) $scheme->scheme_version);
        // Legacy schemes created before scheme_version was stored remain eligible.
        if ($version !== '' && strcasecmp($version, self::DDUGKY_2_SCHEME_VERSION) !== 0) {
            return false;
        }

        if ($scheme->commenced_on instanceof CarbonInterface && $scheme->commenced_on->lte('2025-03-31')) {
            return false;
        }

        return true;
    }

    public function centerEligibleForDdugkyInspection(?Center $center): bool
    {
        if (! $center instanceof Center) {
            return false;
        }

        $center->loadMissing('scheme');

        return $this->schemeEligibleForDdugkyInspection($center->scheme);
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

        if (! $parameter->enabled) {
            return ['status' => null, 'applicable' => false, 'inactive' => true, 'reason' => 'disabled_by_admin'];
        }

        $rule = $parameter->applicability_rule;
        $centreStage = $center->centre_stage ?: 'pre_opening_inspection';
        $preOpening = \App\Support\Inspection\InspectionCatalog::isPreOpeningStage($centreStage);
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

        if ($rule === 'centre_operational' && $preOpening) {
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
     * @return array{status: string, applicable: bool, inactive: bool, reason: string, scope: string}
     */
    public function evaluateDocument(
        string $code,
        Center $center,
        ?InspectionBatch $batch = null,
        bool $hasPreviousInspection = false,
        ?CarbonInterface $today = null,
    ): array {
        $today ??= now();
        $centreStage = $center->centre_stage ?: 'pre_opening_inspection';
        $preOpening = \App\Support\Inspection\InspectionCatalog::isPreOpeningStage($centreStage);
        $residential = in_array($center->residential_type, ['residential', 'hybrid'], true);
        $batchStage = $batch?->batch_stage ?: 'admission_enrollment';
        $scope = $this->documentScope($code);

        if (in_array($code, ['DOC02', 'DOC10'], true) && ! $residential) {
            return $this->documentResult('not_applicable', 'non_residential_centre', $scope);
        }

        if ($code === 'DOC23' && ! $hasPreviousInspection) {
            return $this->documentResult('not_applicable', 'no_previous_inspection', $scope);
        }

        if (in_array($code, ['DOC08', 'DOC19', 'DOC21', 'DOC22'], true) && \App\Support\Inspection\InspectionCatalog::isPreOpeningStage($centreStage)) {
            return $this->documentResult('not_yet_due', 'centre_not_yet_operational', $scope);
        }

        if ($scope === 'batch' && $batch instanceof InspectionBatch) {
            if (in_array($code, ['DOC07', 'DOC13', 'DOC14', 'DOC17'], true) && $batchStage === 'admission_enrollment') {
                return $this->documentResult('not_yet_due', 'training_not_started', $scope);
            }

            if (in_array($code, ['DOC15', 'DOC18'], true) && $batch->has_ojt === false) {
                return $this->documentResult('not_applicable', 'course_without_ojt', $scope);
            }

            if ($code === 'DOC15' && $batch->has_ojt !== false && ! $this->stageReached($batchStage, 'on_the_job_training')) {
                return $this->documentResult('not_yet_due', 'ojt_stage_not_reached', $scope);
            }

            if ($code === 'DOC18' && $batch->has_ojt !== false && ! $this->stageReached($batchStage, 'assessment_certification')) {
                return $this->documentResult('not_yet_due', 'ojt_certificates_not_yet_due', $scope);
            }

            if ($code === 'DOC16') {
                if ($batch->assessment_due_on && $batch->assessment_due_on->gt($today)) {
                    return $this->documentResult('not_yet_due', 'assessment_due_date_not_reached', $scope);
                }
                if (! $this->stageReached($batchStage, 'assessment_certification') && $batch->assessment_due_on === null) {
                    return $this->documentResult('not_verified', 'assessment_due_date_unknown', $scope);
                }
            }
        }

        return $this->documentResult('not_verified', 'requires_verification', $scope);
    }

    public function documentScope(string $code): string
    {
        return in_array($code, ['DOC05', 'DOC06', 'DOC07', 'DOC12', 'DOC13', 'DOC14', 'DOC15', 'DOC16', 'DOC17', 'DOC18'], true)
            ? 'batch'
            : 'centre';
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

    /**
     * @return array{status: string, applicable: bool, inactive: bool, reason: string, scope: string}
     */
    private function documentResult(string $status, string $reason, string $scope): array
    {
        return [
            'status' => $status,
            'applicable' => ! in_array($status, ['not_applicable', 'not_yet_due'], true),
            'inactive' => false,
            'reason' => $reason,
            'scope' => $scope,
        ];
    }
}
