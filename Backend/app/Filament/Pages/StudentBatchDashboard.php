<?php

namespace App\Filament\Pages;

use App\Models\InspectionBatch;
use App\Models\Scheme;
use App\Models\User;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use App\Support\StudentBatch\StudentBatchCatalog;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class StudentBatchDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Student & Batch Management';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Student Dashboard';

    protected static ?string $title = 'Student Dashboard';

    protected static ?string $slug = 'student-batches';

    protected string $view = 'filament.pages.student-batches';

    public ?int $center_id = null;

    public ?int $scheme_id = null;

    public ?int $batch_id = null;

    public string $trade = '';

    public string $student_status = '';

    public string $is_residential = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(StudentBatchAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $filters = array_filter([
            'center_id' => $this->center_id,
            'scheme_id' => $this->scheme_id,
            'batch_id' => $this->batch_id,
            'trade' => $this->trade !== '' ? $this->trade : null,
            'student_status' => $this->student_status !== '' ? $this->student_status : null,
            'is_residential' => $this->is_residential !== '' ? $this->is_residential : null,
        ], fn ($value) => $value !== null && $value !== '');

        $access = app(StudentBatchAccessService::class);
        $centerIds = $access->centerQuery($user)->pluck('id');

        return app(StudentBatchService::class)->dashboard($user, $filters) + [
            'centres' => $access->centerQuery($user)->orderBy('name')->get(['id', 'name']),
            'schemes' => Scheme::query()->whereIn('id', $access->centerQuery($user)->pluck('scheme_id'))->orderBy('name')->get(['id', 'name']),
            'batches' => InspectionBatch::query()->whereIn('center_id', $centerIds)->orderBy('name')->get(['id', 'name']),
            'trades' => InspectionBatch::query()->whereIn('center_id', $centerIds)->whereNotNull('trade_name')->distinct()->orderBy('trade_name')->pluck('trade_name'),
            'statuses' => StudentBatchCatalog::studentStatuses(),
        ];
    }
}
