<?php

namespace App\Filament\Pages;

use App\Enums\CenterIncomeStatus;
use App\Models\CenterIncome;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\Finance\CenterIncomeAttachmentService;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageCenterIncomes extends Page implements HasForms
{
    use InteractsWithForms;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $slug = 'center-incomes';

    protected static ?string $title = 'Center Income';

    protected string $view = 'filament.pages.manage-center-incomes';

    /** @var array<string, mixed> */
    public array $incomeData = [];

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
                FileUpload::make('documents')
                    ->label('Supporting documents')
                    ->helperText('PDF, JPG, JPEG, or PNG. Remove files before saving if they should not be attached.')
                    ->multiple()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
                    ->maxSize(CenterIncomeAttachmentService::MAX_KILOBYTES)
                    ->maxFiles(CenterIncomeAttachmentService::MAX_COUNT)
                    ->storeFiles(false)
                    ->downloadable()
                    ->openable()
                    ->columnSpanFull(),
            ])
            ->statePath('incomeData');
    }

    /**
     * @return Collection<int, CenterIncome>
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
        $files = $this->uploadedDocuments($data['documents'] ?? null);

        try {
            DB::transaction(function () use ($center, $data, $user, $files): void {
                $income = CenterIncome::query()->create([
                    'center_id' => $center->id,
                    'amount' => $data['amount'],
                    'income_date' => $data['income_date'],
                    'category' => $data['category'],
                    'reference' => $data['reference'] ?? null,
                    'description' => $data['description'] ?? null,
                    'documents' => null,
                    'status' => $data['status'],
                    'created_by_user_id' => $user->id,
                ]);

                $stored = app(CenterIncomeAttachmentService::class)->storeMany($income, $files);
                if ($stored !== []) {
                    $income->update(['documents' => $stored]);
                }
            });
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first() ?: 'Could not save income.')
                ->danger()
                ->send();

            return;
        }

        $this->form->fill([
            'income_date' => now()->toDateString(),
            'status' => CenterIncomeStatus::Verified->value,
            'documents' => [],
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

    /**
     * @return list<UploadedFile>
     */
    private function uploadedDocuments(mixed $documents): array
    {
        if ($documents instanceof UploadedFile) {
            return [$documents];
        }

        if (! is_array($documents)) {
            return [];
        }

        return array_values(array_filter(
            $documents,
            fn ($file): bool => $file instanceof UploadedFile,
        ));
    }
}
