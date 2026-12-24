<?php

namespace App\Support\Inspection;

final class InspectionCatalog
{
    public const CHECKLIST_A = 'A';

    public const CHECKLIST_B = 'B';

    public const CHECKLIST_PTR = 'R';

    public const VERSION_B = 'B-1.0';

    public const VERSION_PTR = 'R-1.0';

    public const TYPE_PRE_TRAINING = 'pre_training';

    public const TYPE_REGULAR = 'regular';

    public const LANGUAGE_MR = 'mr';

    /** @return array<string, mixed> */
    public static function checklistB(): array
    {
        $path = resource_path('inspection/checklist_b_master.json');
        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<string, mixed> */
    public static function preTraining(): array
    {
        return PreTrainingCatalog::master();
    }

    public static function checklistForType(string $type): string
    {
        return $type === self::TYPE_PRE_TRAINING ? self::CHECKLIST_PTR : self::CHECKLIST_B;
    }

    public static function typeLabel(?string $type): string
    {
        return $type === self::TYPE_PRE_TRAINING ? 'Pre-Training Readiness' : 'Regular Centre Inspection';
    }

    /** @return list<string> */
    public static function finalizedStatuses(): array
    {
        return ['submitted', 'finalized'];
    }

    /** @return list<string> */
    public static function openInspectionStatuses(): array
    {
        return ['draft', 'verification_pending', 'returned_for_correction', 'pending_qa_verification', 'pending_coordinator_review'];
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'draft', 'verification_pending' => 'In Progress',
            'pending_qa_verification' => 'Pending QA Verification',
            'pending_coordinator_review' => 'Pending Coordinator Review',
            'returned_for_correction' => 'Returned for Correction',
            'submitted', 'finalized' => 'Finalized',
            default => 'Not Inspected',
        };
    }

    public static function isCompliantStatus(?string $status): bool
    {
        return in_array($status, ['compliant', 'yes'], true);
    }

    public static function isNonCompliantStatus(?string $status): bool
    {
        return in_array($status, ['non_compliant', 'no', 'partially_available'], true);
    }

    public static function normalizeStatus(?string $status): string
    {
        return match ($status) {
            'yes', 'compliant' => 'yes',
            'no', 'non_compliant' => 'no',
            'partially_available' => 'partially_available',
            'not_applicable' => 'not_applicable',
            'not_yet_due' => 'not_yet_due',
            default => 'not_verified',
        };
    }

    /** @return array<string, array{label: string, background: string, color: string, icon: string}> */
    public static function centreStages(): array
    {
        return [
            'centre_setup_in_progress' => [
                'label' => 'Centre Setup in Progress',
                'background' => '#E8EDF0',
                'color' => '#52657C',
                'icon' => 'clipboard',
            ],
            'pre_training_inspection_pending' => [
                'label' => 'Pre-Training Inspection Pending',
                'background' => '#FAEFD9',
                'color' => '#956820',
                'icon' => 'clipboard',
            ],
            'pre_opening_inspection' => [
                'label' => 'Pre-Training Inspection Pending',
                'background' => '#FAEFD9',
                'color' => '#956820',
                'icon' => 'clipboard',
            ],
            'corrections_pending' => [
                'label' => 'Corrections Pending',
                'background' => '#F8E5E5',
                'color' => '#A63E3E',
                'icon' => 'flag',
            ],
            'ready_for_due_diligence' => [
                'label' => 'Ready for Due Diligence',
                'background' => '#EDE5F5',
                'color' => '#70518E',
                'icon' => 'badge',
            ],
            'due_diligence_approval_pending' => [
                'label' => 'Due Diligence Approval Pending',
                'background' => '#F5EACF',
                'color' => '#8C651F',
                'icon' => 'badge',
            ],
            'ready_for_training' => [
                'label' => 'Ready for Training',
                'background' => '#DCEFE7',
                'color' => '#276D59',
                'icon' => 'check',
            ],
            'newly_started_centre' => [
                'label' => 'Newly Started Centre',
                'background' => '#E2ECFA',
                'color' => '#365C91',
                'icon' => 'flag',
            ],
            'operational_training_centre' => [
                'label' => 'Operational Training Centre',
                'background' => '#DCEFF1',
                'color' => '#276C76',
                'icon' => 'building',
            ],
        ];
    }

    /** @return array<string, array{label: string, background: string, color: string, icon: string}> */
    public static function batchStages(): array
    {
        return [
            'admission_enrollment' => [
                'label' => 'Admission & Enrollment',
                'background' => '#E5EBF5',
                'color' => '#435C85',
                'icon' => 'user-plus',
            ],
            'ongoing_classroom_practical' => [
                'label' => 'Ongoing Classroom & Practical Training',
                'background' => '#DCEFF1',
                'color' => '#276C76',
                'icon' => 'book',
            ],
            'on_the_job_training' => [
                'label' => 'On-the-Job Training',
                'background' => '#F9ECD9',
                'color' => '#99651F',
                'icon' => 'briefcase',
            ],
            'assessment_certification' => [
                'label' => 'Assessment & Certification',
                'background' => '#EDE5F5',
                'color' => '#70518E',
                'icon' => 'badge',
            ],
            'placement_employment_verification' => [
                'label' => 'Placement & Employment Verification',
                'background' => '#DCEEE7',
                'color' => '#327565',
                'icon' => 'check',
            ],
            'post_placement_tracking_retention' => [
                'label' => 'Post-Placement Tracking & Retention',
                'background' => '#E8EFDB',
                'color' => '#59773B',
                'icon' => 'chart',
            ],
            'batch_completed' => [
                'label' => 'Batch Completed',
                'background' => '#E8EDF0',
                'color' => '#566773',
                'icon' => 'flag',
            ],
        ];
    }

    /** @return array<string, array{label_en: string, label_mr: string, background: string, color: string}> */
    public static function answerStatuses(): array
    {
        return [
            'yes' => ['label_en' => 'YES', 'label_mr' => 'YES', 'background' => '#E5F3E9', 'color' => '#246B47'],
            'partially_available' => ['label_en' => 'PARTIALLY AVAILABLE', 'label_mr' => 'PARTIALLY AVAILABLE', 'background' => '#FAEFD9', 'color' => '#956820'],
            'no' => ['label_en' => 'NO', 'label_mr' => 'NO', 'background' => '#F8E5E5', 'color' => '#A63E3E'],
            'compliant' => ['label_en' => 'YES', 'label_mr' => 'YES', 'background' => '#E5F3E9', 'color' => '#246B47'],
            'non_compliant' => ['label_en' => 'NO', 'label_mr' => 'NO', 'background' => '#F8E5E5', 'color' => '#A63E3E'],
            'not_applicable' => ['label_en' => 'NOT APPLICABLE', 'label_mr' => 'NOT APPLICABLE', 'background' => '#F0F1F3', 'color' => '#707780'],
            'not_yet_due' => ['label_en' => 'NOT YET DUE', 'label_mr' => 'NOT YET DUE', 'background' => '#E2ECFA', 'color' => '#365C91'],
            'not_verified' => ['label_en' => 'NOT VERIFIED', 'label_mr' => 'NOT VERIFIED', 'background' => '#E8EDF3', 'color' => '#52657C'],
        ];
    }

    public static function centreStageLabel(?string $code): string
    {
        return self::centreStages()[$code ?: 'pre_training_inspection_pending']['label'] ?? 'Pre-Training Inspection Pending';
    }

    public static function batchStageLabel(?string $code): string
    {
        return self::batchStages()[$code ?: 'admission_enrollment']['label'] ?? 'Admission & Enrollment';
    }

    public static function verifiedSfReference(?string ...$clauses): ?string
    {
        foreach ($clauses as $clause) {
            $value = trim((string) $clause);
            if ($value !== '' && preg_match('/\bSF\s*[0-9]/i', $value) === 1) {
                return $value;
            }
        }

        return null;
    }

    public static function isPreOpeningStage(?string $stage): bool
    {
        return in_array($stage ?: 'pre_opening_inspection', [
            'pre_opening_inspection',
            'centre_setup_in_progress',
            'pre_training_inspection_pending',
            'corrections_pending',
            'ready_for_due_diligence',
            'due_diligence_approval_pending',
            'ready_for_training',
        ], true);
    }
}
