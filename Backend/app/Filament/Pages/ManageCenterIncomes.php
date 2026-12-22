<?php

namespace App\Filament\Pages;

use App\Enums\CenterIncomeStatus;
use App\Models\CenterIncome;
use App\Models\User;
use App\Services\AdminCenterContext;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ManageCenterIncomes extends Page implements HasForms
{
    use InteractsWithForms;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $slug = 'center-incomes';

    protected static ?string $title = 'Center Income';

    protected string $view = 'filament.pages.manage-center-incomes';

    public ?array $incomeData = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->isDirector() || $user->isCenterCoordinator() || $user->isAdmin());
    }

    public function mount(): void
    {
        $this->form->fill([
            'income_date' => now()->toDateString(),
            'status' => CenterIncomeStatus::Verified->value,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('amount')->numeric()->required()->minValue(0.01),
                DatePicker::make('income_date')->required(),
                TextInput::make('category')->required()->maxLength(120),
                TextInput::make('reference')->maxLength(120),
                Textarea::make('description')->rows(3),
                Select::make('status')
                    ->options([
                        CenterIncomeStatus::Draft->value => CenterIncomeStatus::Draft->label(),
                        CenterIncomeStatus::Verified->value => CenterIncomeStatus::Verified->label(),
                    ])
                    ->required(),
            ])
            ->statePath('incomeData');
    }

  /**
   * @return \Illuminate\Support\Collection<int, CenterIncome>
   */
    public function incomes()
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            return collect();
        }
        $center = app(AdminCenterContext::class)->centerFor($user);
        if ($center === null) {
            return collect();
        }

        return CenterIncome::query()
            ->where('center_id', $center->id)
            ->whereNot('status', CenterIncomeStatus::Cancelled)
            ->orderByDesc('income_date')
            ->limit(100)
            ->get();
    }

    public function saveIncome(): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        $center = app(AdminCenterContext::class)->centerFor($user);
        abort_if($center === null, 422, 'Select a center first.');

        $data = $this->form->getState();
        CenterIncome::query()->create([
            'center_id' => $center->id,
            'amount' => $data['amount'],
            'income_date' => $data['income_date'],
            'category' => $data['category'],
            'reference' => $data['reference'] ?? null,
            'description' => $data['description'] ?? null,
            'status' => $data['status'],
            'created_by_user_id' => $user->id,
        ]);

        $this->form->fill([
            'income_date' => now()->toDateString(),
            'status' => CenterIncomeStatus::Verified->value,
        ]);

        Notification::make()->title('Income recorded')->success()->send();
    }

    public function cancelIncome(int $incomeId): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        $center = app(AdminCenterContext::class)->centerFor($user);
        abort_if($center === null, 422);

        $income = CenterIncome::query()->whereKey($incomeId)->where('center_id', $center->id)->firstOrFail();
        $income->update(['status' => CenterIncomeStatus::Cancelled]);
        Notification::make()->title('Income cancelled')->success()->send();
    }
}