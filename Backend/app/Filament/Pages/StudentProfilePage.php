<?php

namespace App\Filament\Pages;

use App\Models\Admission;
use App\Models\User;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class StudentProfilePage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Student Profile';

    protected static ?string $slug = 'student-batches/student-profile';

    protected string $view = 'filament.pages.student-batches-profile';

    public ?Admission $admission = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(StudentBatchAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }

    public function mount(): void
    {
        $this->admission = Admission::query()->findOrFail((int) request()->query('admission'));
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        abort_unless($this->admission instanceof Admission, 404);

        return app(StudentBatchService::class)->profile($user, $this->admission);
    }
}
