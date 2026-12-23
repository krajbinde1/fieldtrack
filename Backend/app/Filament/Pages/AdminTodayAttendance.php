<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\AdminDashboardService;
use Filament\Pages\Page;

class AdminTodayAttendance extends Page
{
    protected static ?string $slug = 'today-attendance';

    protected static ?string $title = "Today's Attendance";

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.admin-today-attendance';

    public string $projectId = '';

    public string $centerId = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->projectId = (string) request('project', '');
        $this->centerId = (string) request('center', '');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        return app(AdminDashboardService::class)->attendanceByCenter($user, [
            'project_id' => $this->projectId !== '' ? (int) $this->projectId : null,
            'center_id' => $this->centerId !== '' ? (int) $this->centerId : null,
        ]);
    }

    public function openCenter(int $centerId): mixed
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        return redirect()->to(app(AdminDashboardService::class)->openCenterUrl($user, $centerId, 'attendance'));
    }
}
