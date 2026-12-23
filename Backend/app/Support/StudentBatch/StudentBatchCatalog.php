<?php

namespace App\Support\StudentBatch;

use App\Support\Inspection\InspectionCatalog;

final class StudentBatchCatalog
{
    /** @return array<string, string> */
    public static function studentStatuses(): array
    {
        return [
            'active' => 'Active',
            'withdrawn' => 'Withdrawn',
            'dropout' => 'Dropout',
            'completed' => 'Completed',
        ];
    }

    /** @return array<string, string> */
    public static function enrollmentStatuses(): array
    {
        return [
            'enrolled' => 'Enrolled',
            'transferred' => 'Transferred',
            'withdrawn' => 'Withdrawn',
            'dropout' => 'Dropout',
            'completed' => 'Completed',
        ];
    }

    /** @return array<string, string> */
    public static function attendanceStatuses(): array
    {
        return [
            'present' => 'Present',
            'absent' => 'Absent',
        ];
    }

    /** @return array<string, string> */
    public static function ojtStatuses(): array
    {
        return [
            'not_applicable' => 'Not Applicable',
            'scheduled' => 'Scheduled',
            'not_yet_due' => 'Not Yet Due',
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
            'interrupted' => 'Interrupted/Withdrawn',
        ];
    }

    /** @return array<string, string> */
    public static function assessmentStatuses(): array
    {
        return [
            'scheduled' => 'Scheduled',
            'not_yet_due' => 'Not Yet Due',
            'completed' => 'Completed',
            'absent' => 'Absent',
            'reassessment_required' => 'Reassessment Required',
            'passed' => 'Passed',
            'failed' => 'Failed',
        ];
    }

    /** @return array<string, string> */
    public static function placementStatuses(): array
    {
        return [
            'not_yet_due' => 'Not Yet Due',
            'placement_pending' => 'Placement Pending',
            'offer_received' => 'Offer Received',
            'joined' => 'Joined',
            'verified' => 'Verified Placement',
            'left' => 'Employment Left',
            'replacement' => 'Replacement Placement',
        ];
    }

    /** @return list<array{code: string, name: string, acknowledgement: bool, asset: bool}> */
    public static function defaultEntitlements(): array
    {
        return [
            ['code' => 'uniform', 'name' => 'Uniform', 'acknowledgement' => true, 'asset' => false],
            ['code' => 'welcome_kit', 'name' => 'Welcome Kit', 'acknowledgement' => true, 'asset' => false],
            ['code' => 'training_material', 'name' => 'Training Material', 'acknowledgement' => false, 'asset' => false],
            ['code' => 'student_id', 'name' => 'Student ID Card', 'acknowledgement' => true, 'asset' => false],
            ['code' => 'tablet', 'name' => 'Tablet', 'acknowledgement' => true, 'asset' => true],
            ['code' => 'insurance', 'name' => 'Insurance', 'acknowledgement' => false, 'asset' => false],
            ['code' => 'food', 'name' => 'Food Entitlement', 'acknowledgement' => false, 'asset' => false],
            ['code' => 'travel', 'name' => 'Travel Support', 'acknowledgement' => false, 'asset' => false],
        ];
    }

    public static function batchStages(): array
    {
        return InspectionCatalog::batchStages();
    }
}
