<?php

namespace App\Filament\Pages;

use App\Models\Center;
use App\Models\Scheme;
use App\Models\User;
use App\Services\Wallets\WalletService;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AddCenterWalletFunds extends Page implements HasForms
{
    use InteractsWithForms;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance Management';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Add Funds';

    protected static ?string $title = 'Add Funds';

    protected static ?string $slug = 'center-wallets/add-funds';

    protected string $view = 'filament.pages.center-wallet-form';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $centerId = request()->integer('center') ?: null;
        $center = $centerId ? Center::query()->with('scheme')->find($centerId) : null;
        $summary = $center instanceof Center ? app(WalletService::class)->summary(app(WalletService::class)->ensureForCenter($center)) : null;
        $this->form->fill([
            'scheme_id' => $center?->scheme_id,
            'center_id' => $center?->id,
            'center_manager_name' => $summary['center_manager_name'] ?? '—',
            'current_balance' => isset($summary['current_balance']) ? '₹'.number_format((float) $summary['current_balance'], 2) : '—',
            'payment_date' => now()->toDateString(),
            'payment_mode' => 'bank_transfer',
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Record a petty cash transfer')->schema([
                Select::make('scheme_id')->label('Project')->options(fn (): array => Scheme::query()->orderBy('name')->pluck('name', 'id')->all())->required()->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('center_id', null);
                        $set('center_manager_name', '—');
                        $set('current_balance', '—');
                    }),
                Select::make('center_id')->label('Select Center')->required()->live()
                    ->options(fn (Get $get): array => Center::query()->when($get('scheme_id'), fn ($query, $schemeId) => $query->where('scheme_id', $schemeId))->orderBy('name')->pluck('name', 'id')->all())
                    ->afterStateUpdated(function (Set $set, mixed $state): void {
                        if (! $state) {
                            return;
                        }
                        $summary = app(WalletService::class)->summary(app(WalletService::class)->ensureForCenter((int) $state));
                        $set('center_manager_name', $summary['center_manager_name'] ?? '—');
                        $set('current_balance', '₹'.number_format((float) $summary['current_balance'], 2));
                    }),
                TextInput::make('center_manager_name')->label('Center Manager')->disabled()->dehydrated(false),
                TextInput::make('current_balance')->label('Current Wallet Balance')->disabled()->dehydrated(false),
                DatePicker::make('payment_date')->label('Payment Date')->required()->maxDate(now()),
                TextInput::make('amount')->label('Payment Amount')->required()->numeric()->minValue(0.01),
                Select::make('payment_mode')->label('Payment Mode')->required()->options([
                    'cash' => 'Cash',
                    'bank_transfer' => 'Bank Transfer',
                    'upi' => 'UPI',
                    'cheque' => 'Cheque',
                    'other' => 'Other',
                ]),
                TextInput::make('payment_reference')->label('Transaction Reference / UTR Number')->maxLength(120),
                FileUpload::make('attachment')->label('Payment Receipt Attachment')->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])->maxSize(5120)->storeFiles(false),
                Textarea::make('remarks')->label('Remarks')->maxLength(2000),
                Hidden::make('idempotency_key'),
            ])->columns(2),
        ])->statePath('data');
    }

    public function save(): void
    {
        abort_unless(auth()->user() instanceof User, 403);
        try {
            $state = $this->form->getState();
            $file = $state['attachment'] ?? null;
            if (is_array($file)) {
                $file = reset($file) ?: null;
            }
            app(WalletService::class)->addFunds(auth()->user(), $state, $file instanceof UploadedFile ? $file : null);
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not add funds.')->danger()->send();

            return;
        }

        Notification::make()->title('Funds added to the center wallet')->success()->send();
        $this->redirect(CenterWalletOverview::getUrl());
    }
}
