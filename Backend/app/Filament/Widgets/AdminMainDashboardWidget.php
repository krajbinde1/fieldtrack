<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Services\AdminDashboardService;
use App\Support\AttendanceCalendar;
use Filament\Widgets\Widget;
use Livewire\Attributes\Url;
use Throwable;

class AdminMainDashboardWidget extends Widget
{
    protected string $view = 'filament.widgets.admin-main-dashboard-widget';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static bool $isDiscovered = false;

    #[Url(as: 'project')]
    public string $projectId = '';

    #[Url(as: 'center')]
    public string $centerId = '';

    #[Url(as: 'month')]
    public string $month = '';

    #[Url(as: 'year')]
    public string $year = '';

    public string $search = '';

    public string $sortColumn = 'name';

    public string $direction = 'asc';

    public int $page = 1;

    public ?string $error = null;

    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public function mount(): void
    {
        $today = AttendanceCalendar::today();
        if ($this->month === '') {
            $this->month = (string) $today->month;
        }
        if ($this->year === '') {
            $this->year = (string) $today->year;
        }
    }

    public function updatedProjectId(): void
    {
        $this->centerId = '';
        $this->page = 1;
    }

    public function updatedCenterId(): void
    {
        $this->page = 1;
    }

    public function updatedMonth(): void
    {
        $this->page = 1;
    }

    public function updatedYear(): void
    {
        $this->page = 1;
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    public function resetFilters(): void
    {
        $today = AttendanceCalendar::today();
        $this->projectId = '';
        $this->centerId = '';
        $this->month = (string) $today->month;
        $this->year = (string) $today->year;
        $this->search = '';
        $this->sortColumn = 'name';
        $this->direction = 'asc';
        $this->page = 1;
        $this->error = null;
    }

    public function sortBy(string $column): void
    {
        if ($this->sortColumn === $column) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortColumn = $column;
            $this->direction = 'asc';
        }
        $this->page = 1;
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    public function openCenter(int $centerId, string $target = 'dashboard'): mixed
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        return redirect()->to(app(AdminDashboardService::class)->openCenterUrl($user, $centerId, $target));
    }

    public function openFiltered(string $url, ?int $centerId = null): mixed
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        if ($centerId !== null && $centerId > 0) {
            app(\App\Services\AdminCenterContext::class)->select($user, $centerId);
        }

        return redirect()->to($url);
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $user = auth()->user();
        $service = app(AdminDashboardService::class);

        try {
            $service->assertAdmin($user instanceof User ? $user : null);
            $filters = $this->filters();
            $overview = $service->overview($user, $filters);
            $table = $service->centerPerformance($user, $filters + [
                'search' => $this->search,
                'sort' => $this->sortColumn,
                'direction' => $this->direction,
                'page' => $this->page,
            ]);
            $options = $service->filterOptions($user, $filters['project_id']);
            $this->error = null;

            return [
                'overview' => $overview,
                'table' => $table,
                'options' => $options,
            ];
        } catch (Throwable $exception) {
            report($exception);
            $this->error = 'Dashboard data could not be loaded. Please refresh and try again.';

            return [
                'overview' => null,
                'table' => ['rows' => [], 'total' => 0, 'page' => 1, 'per_page' => 10, 'last_page' => 1],
                'options' => ['projects' => [], 'centers' => [], 'years' => []],
            ];
        }
    }

    /**
     * @return array{project_id: ?int, center_id: ?int, month: int, year: int}
     */
    private function filters(): array
    {
        return [
            'project_id' => $this->projectId !== '' ? (int) $this->projectId : null,
            'center_id' => $this->centerId !== '' ? (int) $this->centerId : null,
            'month' => (int) $this->month,
            'year' => (int) $this->year,
        ];
    }
}
