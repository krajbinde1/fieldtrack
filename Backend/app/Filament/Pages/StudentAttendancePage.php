<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class StudentAttendancePage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Student & Batch Management';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Student Attendance';

    protected static ?string $title = 'Student Attendance';

    protected static ?string $slug = 'student-batches/attendance';

    protected string $view = 'filament.pages.student-batches-attendance';

    public ?int $inspection_batch_id = null;

    public ?int $admission_id = null;

    public ?string $attendance_date = null;

    public string $status = 'present';

    public string $source = 'internal';

    public string $reason = '';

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

    public function mount(): void
    {
        $this->attendance_date = now()->toDateString();
    }

    public function recordAttendance(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(StudentBatchService::class)->recordAttendance($user, [
                'inspection_batch_id' => $this->inspection_batch_id,
                'admission_id' => $this->admission_id,
                'attendance_date' => $this->attendance_date,
                'status' => $this->status,
                'source' => $this->source,
                'reason' => $this->reason ?: 'Authorized correction',
            ]);
            $this->message = 'Student attendance saved.';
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

        return [
            'metrics' => $service->dashboard($user)['metrics'] ?? [],
            'records' => $service->attendanceRecords($user),
            'batches' => $service->batches($user),
            'students' => $service->students($user),
            'can_record' => app(StudentBatchAccessService::class)->canRecordAttendance($user),
            'note' => 'Student attendance is separate from employee attendance. Internally recorded attendance is labelled Internal. Official biometric systems are not replaced.',
        ];
    }
}
