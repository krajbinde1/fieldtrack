<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HighlightsAdminNavigation;
use App\Models\User;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class StudentsPage extends Page
{
    use HighlightsAdminNavigation;

    /**
     * @return list<string>
     */
    public static function adminNavigationActivePaths(): array
    {
        return [
            'admin/student-batches',
            'admin/student-batches/students',
            'admin/student-batches/student-profile',
            'admin/student-batches/entitlements',
            'admin/student-batches/reports',
        ];
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Student & Batch Management';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Students';

    protected static ?string $title = 'Students';

    protected static ?string $slug = 'student-batches/students';

    protected string $view = 'filament.pages.student-batches-students';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(StudentBatchAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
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
            'students' => $service->students($user),
        ];
    }
}
