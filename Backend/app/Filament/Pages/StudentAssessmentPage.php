<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use App\Support\StudentBatch\StudentBatchCatalog;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class StudentAssessmentPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Student & Batch Management';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Assessment & Certification';

    protected static ?string $title = 'Assessment & Certification';

    protected static ?string $slug = 'student-batches/assessment';

    protected string $view = 'filament.pages.student-batches-assessment';

    public ?int $inspection_batch_id = null;

    public ?int $admission_id = null;

    public string $assessment_type = '';

    public string $assessment_agency = '';

    public ?string $scheduled_on = null;

    public ?string $actual_on = null;

    public ?string $marks = null;

    public string $result = '';

    public string $status = 'scheduled';

    public ?int $student_assessment_id = null;

    public string $certification_agency = '';

    public string $certificate_number = '';

    public ?string $issued_on = null;

    public string $verification_status = 'pending';

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(StudentBatchAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function saveAssessment(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(StudentBatchService::class)->saveAssessment($user, [
                'inspection_batch_id' => $this->inspection_batch_id,
                'admission_id' => $this->admission_id,
                'assessment_type' => $this->assessment_type ?: null,
                'assessment_agency' => $this->assessment_agency ?: null,
                'scheduled_on' => $this->scheduled_on,
                'actual_on' => $this->actual_on,
                'marks' => $this->marks,
                'result' => $this->result ?: null,
                'status' => $this->status,
            ]);
            $this->message = 'Assessment record saved. Previous attempts are retained.';
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    public function saveCertification(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(StudentBatchService::class)->saveCertification($user, [
                'admission_id' => $this->admission_id,
                'student_assessment_id' => $this->student_assessment_id,
                'certification_agency' => $this->certification_agency ?: null,
                'certificate_number' => $this->certificate_number ?: null,
                'issued_on' => $this->issued_on,
                'verification_status' => $this->verification_status,
            ]);
            $this->message = 'Certification record saved.';
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $service = app(StudentBatchService::class);
        $records = $service->assessmentRecords($user);

        return [
            'metrics' => $service->dashboard($user)['metrics'] ?? [],
            'assessments' => $records['assessments'] ?? [],
            'certifications' => $records['certifications'] ?? [],
            'batches' => $service->batches($user),
            'students' => $service->students($user),
            'statuses' => StudentBatchCatalog::assessmentStatuses(),
            'can_manage' => app(StudentBatchAccessService::class)->canManage($user),
            'note' => 'A student is not marked certified merely because training is completed. Reassessment history is retained.',
        ];
    }
}
