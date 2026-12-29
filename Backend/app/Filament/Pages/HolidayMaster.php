<?php

namespace App\Filament\Pages;

use App\Models\Center;
use App\Models\HolidayMaster as HolidayMasterRecord;
use App\Models\Scheme;
use App\Models\User;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\PayrollService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class HolidayMaster extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Holiday Master';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $title = 'Holiday Master';

    protected static ?string $slug = 'holiday-master';

    protected string $view = 'filament.pages.holiday-master';

    public string $name = '';

    public string $holidayDate = '';

    public bool $isPaid = true;

    public string $scope = 'organization';

    public string $state = '';

    public $schemeId = null;

    public $centerId = null;

    public ?string $error = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->holidayDate = now()->toDateString();
    }

    public function save(): void
    {
        $this->error = null;
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->isAdmin(), 403);

        try {
            app(PayrollService::class)->saveHolidayMaster($actor, [
                'name' => $this->name,
                'holiday_date' => $this->holidayDate,
                'is_paid' => $this->isPaid,
                'scope' => $this->scope,
                'state' => $this->state,
                'scheme_id' => $this->schemeId,
                'center_id' => $this->centerId,
            ]);
            $this->name = '';
            Notification::make()->title('Holiday saved. Approved payroll is unchanged.')->success()->send();
        } catch (PayrollException $exception) {
            $this->error = $exception->getMessage();
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, HolidayMasterRecord>
     */
    public function holidays()
    {
        return HolidayMasterRecord::query()->orderByDesc('holiday_date')->limit(200)->get();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Center>
     */
    public function centers()
    {
        return Center::query()->orderBy('name')->get();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Scheme>
     */
    public function schemes()
    {
        return Scheme::query()->orderBy('name')->get();
    }
}
