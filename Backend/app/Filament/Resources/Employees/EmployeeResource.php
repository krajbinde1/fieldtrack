<?php

namespace App\Filament\Resources\Employees;

use App\Enums\CenterStaffRole;
use App\Enums\UserRole;
use App\Filament\Concerns\ScopesRecordsByOrganization;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Filament\Support\ProfilePhotoFields;
use App\Filament\Support\BankAccountFields;
use App\Filament\Support\SalaryFormFields;
use App\Filament\Support\UserFormLayout;
use App\Models\Employee;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\CenterStaffCredentialService;
use App\Services\OrganizationAccessService;
use App\Support\LoginId;
use App\Support\UserIdentity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EmployeeResource extends Resource
{
    use ScopesRecordsByOrganization;

    protected static ?string $model = Employee::class;

    protected static ?string $slug = 'center-users';

    protected static ?string $navigationLabel = 'Users';

    protected static ?string $modelLabel = 'User';

    protected static ?string $pluralModelLabel = 'Users';

    protected static string|\UnitEnum|null $navigationGroup = 'HR & Payroll Management';

    protected static ?int $navigationSort = 0;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function getNavigationLabel(): string
    {
        if (auth()->user()?->isCenterCoordinator() === true) {
            return 'Team Management';
        }

        return static::$navigationLabel ?? 'Users';
    }

    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        return $user?->isCenterManager() === true || $user?->isCenterCoordinator() === true;
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return array_map(
            fn (NavigationItem $item): NavigationItem => $item->visible(
                fn (): bool => ! app(AdminCenterContext::class)->showsCenterModuleNavigation(),
            ),
            parent::getNavigationItems(),
        );
    }

    public static function getPluralModelLabel(): string
    {
        if (auth()->user()?->isCenterCoordinator() === true) {
            return 'Team Management';
        }

        return static::$pluralModelLabel ?? 'Users';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->isAdmin() === true
            || $user?->isCenterManager() === true
            || $user?->isCenterCoordinator() === true;
    }

    public static function canCreate(): bool
    {
        $user = auth()->user();

        return (bool) ($user && app(OrganizationAccessService::class)->canManageCenterUsers($user));
    }

    public static function canEdit($record): bool
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $record instanceof Employee) {
            return false;
        }

        if ($user->isAdmin()) {
            return ! static::linkedAccountIsProtected($record);
        }

        return app(OrganizationAccessService::class)->canManageCenterUsers($user, $record->center);
    }

    public static function linkedAccountIsProtected(Employee $employee): bool
    {
        $account = $employee->user;

        return $account instanceof User && $account->hasAnyRole([
            UserRole::Admin,
            UserRole::Director,
            UserRole::CenterCoordinator,
            UserRole::CenterManager,
        ]);
    }

    public static function canDelete(Model $record): bool
    {
        $actor = auth()->user();

        return $actor instanceof User
            && $record instanceof Employee
            && app(OrganizationAccessService::class)->canDeleteManagedEmployee($actor, $record);
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return static::canDelete($record)
            ? Response::allow()
            : Response::deny('You cannot delete this user.');
    }

    public static function deleteManagedEmployee(Employee $employee): bool
    {
        $actor = auth()->user();

        abort_unless(
            $actor instanceof User && app(OrganizationAccessService::class)->canDeleteManagedEmployee($actor, $employee),
            403,
        );

        return $employee->deleteIfUnused();
    }

    private static function identityRule(Get $get, ?Employee $record): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
            if ((string) $get('staff_role') === UserRole::CenterManager->value) {
                return;
            }

            try {
                UserIdentity::assertAvailable(
                    (string) $get('full_name'),
                    (string) $get('mobile'),
                    ignoreEmployeeId: $record?->id,
                    ignoreUserId: $record?->user?->id,
                    allowEmployeeReuse: $record === null,
                    attribute: $attribute,
                );
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();
                $fail(is_string($message) ? $message : UserIdentity::LOGIN_TAKEN);
            }
        };
    }

    public static function form(Schema $schema): Schema
    {
        $access = app(OrganizationAccessService::class);
        $user = auth()->user();
        $centerIds = $user ? ($access->visibleCenterIds($user) ?? []) : [];
        $singleCenter = count($centerIds) === 1;
        $requestedCenter = (int) request()->query('center_id', 0);
        $defaultCenter = in_array($requestedCenter, $centerIds, true)
            ? $requestedCenter
            : ($singleCenter ? $centerIds[0] : null);

        return UserFormLayout::configure($schema)->components([
            UserFormLayout::styles(),
            UserFormLayout::personalInformation([
                ProfilePhotoFields::upload(),
                TextInput::make('full_name')
                    ->label('Full Name')
                    ->required()
                    ->maxLength(255)
                    ->autocomplete('off')
                    ->extraInputAttributes(['autocomplete' => 'off'])
                    ->rule(fn (Get $get, ?Employee $record): \Closure => self::identityRule($get, $record)),
                TextInput::make('email')
                    ->label('Email Address')
                    ->email()
                    ->nullable()
                    ->autocomplete('off')
                    ->extraInputAttributes(['autocomplete' => 'off']),
                TextInput::make('mobile')
                    ->label('Mobile Number')
                    ->required()
                    ->length(10)
                    ->regex('/^[6-9][0-9]{9}$/')
                    ->autocomplete('off')
                    ->extraInputAttributes(['autocomplete' => 'off'])
                    ->rule(fn (Get $get, ?Employee $record): \Closure => self::identityRule($get, $record))
                    ->helperText(fn (string $operation): string => $operation === 'create'
                        ? 'Login ID will be this number. Default password is the last 4 digits. You do not need to enter a Login ID or Password.'
                        : 'Changing this number does not change the password. Use Reset Password to set it to the last 4 digits.'),
            ]),
            UserFormLayout::loginAccess([
                Select::make('center_id')
                    ->label('Assigned Centers')
                    ->options(fn (): array => $user
                        ? $access->centerQuery($user)->orderBy('name')->pluck('name', 'id')->all()
                        : [])
                    ->required()
                    ->preload()
                    ->searchable()
                    ->native(false)
                    ->default($defaultCenter)
                    ->disabled($singleCenter)
                    ->dehydrated(),
                Select::make('staff_role')
                    ->label('Login Role')
                    ->options(function (string $operation): array {
                        $options = CenterStaffRole::options();
                        $actor = auth()->user();
                        if ($operation === 'create' && $actor instanceof User && $actor->isCenterCoordinator()) {
                            return [UserRole::CenterManager->value => UserRole::CenterManager->label()] + $options;
                        }

                        return $options;
                    })
                    ->required()
                    ->live()
                    ->native(false),
                Placeholder::make('designation_display')
                    ->label('Designation')
                    ->content(function (Get $get): string {
                        $role = (string) $get('staff_role');
                        if ($role === UserRole::CenterManager->value) {
                            return UserRole::CenterManager->label();
                        }

                        return $role !== '' ? CenterStaffRole::tryFromMixed($role)->label() : 'Select a Login Role';
                    }),
                TextInput::make('login_id')
                    ->label('Login ID')
                    ->maxLength(255)
                    ->autocomplete('off')
                    ->extraInputAttributes([
                        'autocomplete' => 'off',
                        'data-lpignore' => 'true',
                        'data-1p-ignore' => 'true',
                    ])
                    ->visible(fn (): bool => auth()->user()?->isAdmin() === true)
                    ->required(fn (): bool => auth()->user()?->isAdmin() === true)
                    ->dehydrated(fn (): bool => auth()->user()?->isAdmin() === true),
                TextInput::make('travel_km_rate')
                    ->label('Travelling KM Rate (₹ per KM)')
                    ->numeric()
                    ->nullable()
                    ->rule(fn (Get $get): \Closure => self::mobilizerMeasureRule($get, 0.01, 9999))
                    ->required(fn (Get $get, string $operation): bool => $operation === 'create' && $get('staff_role') === CenterStaffRole::Mobilizer->value)
                    ->visible(fn (Get $get): bool => $get('staff_role') === CenterStaffRole::Mobilizer->value)
                    ->dehydrated(fn (Get $get): bool => $get('staff_role') === CenterStaffRole::Mobilizer->value),
                TextInput::make('monthly_km_limit')
                    ->label('Monthly Allowed KM Limit')
                    ->numeric()
                    ->nullable()
                    ->rule(fn (Get $get): \Closure => self::mobilizerMeasureRule($get, 0.01, 99999))
                    ->required(fn (Get $get, string $operation): bool => $operation === 'create' && $get('staff_role') === CenterStaffRole::Mobilizer->value)
                    ->visible(fn (Get $get): bool => $get('staff_role') === CenterStaffRole::Mobilizer->value)
                    ->dehydrated(fn (Get $get): bool => $get('staff_role') === CenterStaffRole::Mobilizer->value),
            ]),
            UserFormLayout::accountSettings([
                Toggle::make('status')->label('Active Account')->default(true),
            ]),
            ...SalaryFormFields::schema(forEmployeeForm: true),
            ...BankAccountFields::schema(forEmployeeForm: true),
            UserFormLayout::organization([
                TextInput::make('scheme_name')
                    ->label('Scheme / Project')
                    ->disabled()
                    ->dehydrated(false),
                TextInput::make('center_manager_name')
                    ->label('Center Manager')
                    ->disabled()
                    ->dehydrated(false),
            ])->visibleOn('edit'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['center', 'assignedCenters', 'user', 'bankDetails']))
            ->columns([
                \Filament\Tables\Columns\ImageColumn::make('profile_photo_path')
                    ->label('')
                    ->circular()
                    ->disk('public')
                    ->defaultImageUrl(fn (Employee $record): string => 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><rect width="64" height="64" rx="32" fill="#15336B"/><text x="32" y="40" text-anchor="middle" fill="#fff" font-size="22" font-family="sans-serif">'.e(app(\App\Services\ProfilePhotoService::class)->initials($record->full_name)).'</text></svg>'))
                    ->getStateUsing(fn (Employee $record): ?string => $record->profile_photo_path),
                TextColumn::make('full_name')->label('Name')->searchable()->sortable(),
                TextColumn::make('mobile')->label('Mobile'),
                TextColumn::make('email')->toggleable(),
                TextColumn::make('user.login_id')->label('Login ID')->searchable(),
                TextColumn::make('bank_account')
                    ->label('Bank Account')
                    ->state(fn (Employee $record): string => $record->bankDetails->firstWhere('is_current', true)?->maskedAccount() ?? '—')
                    ->toggleable(),
                TextColumn::make('staff_role')
                    ->label('Login Role')
                    ->formatStateUsing(fn (?string $state): string => CenterStaffRole::tryFromMixed($state)->label())
                    ->badge(),
                TextColumn::make('assigned_centers')
                    ->label('Center')
                    ->badge()
                    ->state(fn (Employee $record): array => $record->assignedCenterNames()),
                IconColumn::make('status')->boolean()->label('Active'),
            ])
            ->filters([
                SelectFilter::make('staff_role')->label('Login Role')->options(CenterStaffRole::options()),
            ])
            ->recordActions([
                self::updatePhotoAction(),
                EditAction::make(),
                self::resetPasswordAction(),
                self::deleteUserAction(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'edit' => EditEmployee::route('/{record}/edit'),
        ];
    }

    public static function updatePhotoAction(): Action
    {
        return Action::make('updatePhoto')
            ->label('Update Photo')
            ->icon('heroicon-o-camera')
            ->schema([
                ProfilePhotoFields::upload('photo'),
            ])
            ->fillForm(fn (Employee $record): array => ['photo' => $record->profile_photo_path])
            ->action(function (Employee $record, array $data): void {
                $actor = auth()->user();
                abort_unless($actor instanceof User && static::canEdit($record), 403);
                app(\App\Services\ProfilePhotoPersister::class)->applyToEmployee($record, $data['photo'] ?? null);
                Notification::make()->title('Profile photo updated.')->success()->send();
            });
    }

    public static function resetPasswordAction(): Action
    {
        return Action::make('resetPassword')
            ->label('Reset Password')
            ->icon('heroicon-o-key')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Reset Password')
            ->modalDescription('This sets the password to the last 4 digits of the current mobile number. The Login ID is not changed.')
            ->modalSubmitActionLabel('Reset Password')
            ->visible(function (?Employee $record): bool {
                $user = auth()->user();

                return $record !== null
                    && $record->user !== null
                    && $user instanceof User
                    && static::canResetEmployeePassword($user, $record);
            })
            ->action(function (Employee $record): void {
                $actor = auth()->user();
                abort_unless($actor instanceof User && static::canResetEmployeePassword($actor, $record), 403);

                $password = app(CenterStaffCredentialService::class)->resetPassword($record->loadMissing('user'));

                Notification::make()
                    ->title(LoginId::defaultPasswordResetMessage($password))
                    ->success()
                    ->persistent()
                    ->send();
            });
    }

    private static function mobilizerMeasureRule(Get $get, float $min, float $max): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($get, $min, $max): void {
            if ($get('staff_role') !== CenterStaffRole::Mobilizer->value || $value === null || $value === '') {
                return;
            }

            if (! is_numeric($value) || (float) $value < $min || (float) $value > $max) {
                $fail('Enter a value between '.$min.' and '.$max.'.');
            }
        };
    }

    private static function canResetEmployeePassword(User $actor, Employee $record): bool
    {
        if ($record->user === null) {
            return false;
        }

        if ($actor->isAdmin()) {
            return ! static::linkedAccountIsProtected($record);
        }

        return app(OrganizationAccessService::class)->canManageCenterUsers($actor, $record->center);
    }

    public static function deleteUserAction(): Action
    {
        return DeleteAction::make()
            ->label('Delete')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->modalHeading('Delete User')
            ->modalDescription('Permanently delete this user? This cannot be undone. Users with related records cannot be deleted.')
            ->modalSubmitActionLabel('Delete')
            ->visible(fn (Employee $record): bool => static::canDelete($record))
            ->action(function (Employee $record): void {
                if (! static::deleteManagedEmployee($record)) {
                    Notification::make()
                        ->title(Employee::DELETE_BLOCKED_MESSAGE)
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('User deleted.')
                    ->success()
                    ->send();
            });
    }
}
