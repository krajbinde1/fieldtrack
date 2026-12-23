<?php

namespace App\Support\Inspection;

final class InspectionCatalog
{
    public const CHECKLIST_A = 'A';

    public const CHECKLIST_B = 'B';

    public const VERSION_B = 'B-1.0';

    public const LANGUAGE_MR = 'mr';

    /** @return array<string, mixed> */
    public static function checklistB(): array
    {
        $path = resource_path('inspection/checklist_b_master.json');
        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<string, array{label: string, background: string, color: string, icon: string}> */
    public static function centreStages(): array
    {
        return [
            'pre_opening_inspection' => [
                'label' => 'Pre-Opening Inspection',
                'background' => '#EDE7F6',
                'color' => '#6B508D',
                'icon' => 'clipboard',
            ],
            'newly_started_centre' => [
                'label' => 'Newly Started Centre',
                'background' => '#E2ECFA',
                'color' => '#365C91',
                'icon' => 'flag',
            ],
            'operational_training_centre' => [
                'label' => 'Operational Training Centre',
                'background' => '#DCEFE7',
                'color' => '#276D59',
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
            'compliant' => ['label_en' => 'Compliant', 'label_mr' => 'नियमानुसार आहे', 'background' => '#E5F3E9', 'color' => '#246B47'],
            'non_compliant' => ['label_en' => 'Non-Compliant', 'label_mr' => 'नियमानुसार नाही', 'background' => '#F8E5E5', 'color' => '#A63E3E'],
            'not_applicable' => ['label_en' => 'Not Applicable', 'label_mr' => 'लागू नाही', 'background' => '#F0F1F3', 'color' => '#707780'],
            'not_yet_due' => ['label_en' => 'Not Yet Due', 'label_mr' => 'निर्धारित वेळ अद्याप आलेली नाही', 'background' => '#FAEFD9', 'color' => '#956820'],
            'not_verified' => ['label_en' => 'Not Verified', 'label_mr' => 'पडताळणी बाकी आहे', 'background' => '#E8EDF3', 'color' => '#52657C'],
        ];
    }

    public static function centreStageLabel(?string $code): string
    {
        return self::centreStages()[$code ?: 'pre_opening_inspection']['label'] ?? 'Pre-Opening Inspection';
    }

    public static function batchStageLabel(?string $code): string
    {
        return self::batchStages()[$code ?: 'admission_enrollment']['label'] ?? 'Admission & Enrollment';
    }
}
