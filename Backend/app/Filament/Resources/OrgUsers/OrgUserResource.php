<?php

namespace App\Filament\Resources\OrgUsers;

use App\Enums\UserRole;
use App\Filament\Resources\OrgUsers\Pages\CreateOrgUser;
use App\Filament\Resources\OrgUsers\Pages\EditOrgUser;
use App\Filament\Resources\OrgUsers\Pages\ListOrgUsers;
use App\Filament\Resources\OrgUsers\Pages\ViewCenterEmployee;
use App\Filament\Support\CenterAssignmentSelect;
use App\Filament\Support\LoginIdInput;
use App\Filament\Support\ProfilePhotoFields;
use App\Filament\Support\BankAccountFields;
use App\Filament\Support\SalaryFormFields;
use App\Filament\Support\AdminUserSecurityActions;
use App\Filament\Support\UserFormLayout;
use App\Models\Employee;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\OrganizationAccessService;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;

class OrgUserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'users';

    protected static ?string $navigationLabel = 'Team Management';

    protected static ?string $modelLabel = 'User';

    protected static ?string $pluralModelLabel = 'Team Management';

    protected static string|\UnitEnum|null $navigationGroup = 'HR & Payroll Management';

    protected static ?int $navigationSort = 0;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user && app(OrganizationAccessService::class)->canAccessOrgUsers($user));
    }

    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->isCenterCoordinator() || $user->isCenterManager()) {
            return false;
        }

        return static::canAccess();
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

    public static function canCreate(): bool
    {
        $user = auth()->user();

        return (bool) ($user && app(OrganizationAccessService::class)->creatableOrgUserRoles($user) !== []);
    }

    public static function canEdit($record): bool
    {
        $user = auth()->user();

        return (bool) ($user && $record instanceof User && app(OrganizationAccessService::class)->canManageOrgUser($user, $record));
    }

    public static function canDelete($record): bool
    {
        $user = auth()->user();

        return (bool) ($user && $record instanceof User && app(OrganizationAccessService::class)->canDeleteOrgUser($user, $record));
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['headedCenters', 'managedCenters', 'coordinatedCenters', 'directedCenters', 'financeCenters', 'qaCenters', 'employee.center'])
            ->where('is_center_login', false);
        $user = auth()->user();
        $access = app(OrganizationAccessService::class);

        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        $roles = $access->visibleOrgUserRoles($user);
        $query->whereIn('role', $roles);

        if ($user->isAdmin()) {
            $centerId = app(AdminCenterContext::class)->idFor($user);

            return $centerId === null
                ? $query
                : self::constrainUsersByCenterId($query, $centerId);
        }

        if ($user->isDirector() || $user->isCenterCoordinator()) {
            $centerIds = $access->visibleCenterIds($user) ?? [];

            return $query->where(function (Builder $inner) use ($centerIds): void {
                $inner->whereHas('managedCenters', fn ($q) => $q->whereIn('centers.id', $centerIds))
                    ->orWhereHas('coordinatedCenters', fn ($q) => $q->whereIn('centers.id', $centerIds))
                    ->orWhereHas('headedCenters', fn ($q) => $q->whereIn('centers.id', $centerIds))
                    ->orWhereHas('financeCenters', fn ($q) => $q->whereIn('centers.id', $centerIds));
            });
        }

        $centerIds = $access->visibleCenterIds($user) ?? [];

        return $query->where(function (Builder $inner) use ($centerIds): void {
            $inner->whereHas('managedCenters', fn ($q) => $q->whereIn('centers.id', $centerIds))
                ->orWhereHas('coordinatedCenters', fn ($q) => $q->whereIn('centers.id', $centerIds));
        });
    }

    public static function form(Schema $schema): Schema
    {
        $access = app(OrganizationAccessService::class);
        $user = auth()->user();
        $roleOptions = [];
        foreach ($user ? $access->creatableOrgUserRoles($user) : [] as $role) {
            $roleOptions[$role] = UserRole::tryFromMixed($role)->label();
        }

        return UserFormLayout::configure($schema)->components([
            UserFormLayout::styles(),
            UserFormLayout::personalInformation([
                ProfilePhotoFields::upload(),
                TextInput::make('name')
                    ->label('Full Name')
                    ->required()
                    ->maxLength(255)
                    ->autocomplete('off')
                    ->extraInputAttributes(['autocomplete' => 'off']),
                LoginIdInput::emailWithLoginIdSync(),
            ]),
            UserFormLayout::loginAccess([
                Select::make('role')
                    ->label('Login Role')
                    ->options(function (?User $record) use ($roleOptions): array {
                        if ($record instanceof User && $record->role === UserRole::ProjectHead->value) {
                            $roleOptions[UserRole::ProjectHead->value] = UserRole::ProjectHead->label();
                        }

                        return $roleOptions;
                    })
                    ->required()
                    ->live()
                    ->native(false)
                    ->disabled(fn (string $operation): bool => $operation === 'edit' && ! (auth()->user()?->isAdminOrDirector() ?? false)),
                LoginIdInput::fromEmail(),
                TextInput::make('password')
                    ->label('Password')
                    ->password()
                    ->revealable()
                    ->autocomplete('new-password')
                    ->extraInputAttributes([
                        'autocomplete' => 'new-password',
                        'data-lpignore' => 'true',
                        'data-1p-ignore' => 'true',
                    ])
                    ->dehydrated(fn ($state) => filled($state))
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->placeholder(fn (string $operation): ?string => $operation === 'edit' ? 'Leave blank to keep the current password' : null)
                    ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Leave blank to keep the existing password. The current password cannot be retrieved.' : null)
                    ->dehydrateStateUsing(fn (?string $state) => filled($state) ? Hash::make($state) : null),
                CenterAssignmentSelect::make('directedCenters')
                    ->label('Assigned Centers')
                    ->helperText('This Director can view and manage only these centers. Choose one center, several centers, or every center.')
                    ->required(false)
                    ->visible(fn ($get): bool => $get('role') === UserRole::Director->value && auth()->user()?->isAdmin() === true)
                    ->saveRelationshipsUsing(function (User $record, $state): void {
                        abort_unless(auth()->user()?->isAdmin() === true, 403);
                        if (! $record->isDirector()) {
                            return;
                        }

                        $ids = array_values(array_unique(array_map(
                            fn ($id): int => (int) $id,
                            is_array($state) ? $state : [],
                        )));
                        $record->directedCenters()->sync($ids);
                    }),
                Select::make('headedSchemes')
                    ->label('Assigned Project')
                    ->multiple()
                    ->relationship(
                        'headedSchemes',
                        'name',
                        fn (Builder $query) => $query->orderBy('name'),
                    )
                    ->preload()
                    ->visible(fn ($get): bool => $get('role') === UserRole::ProjectHead->value),
                CenterAssignmentSelect::make('headedCenters')
                    ->label('Assigned Centers')
                    ->helperText('Centers this Project Manager can access within authorized projects.')
                    ->visible(fn ($get): bool => $get('role') === UserRole::ProjectHead->value),
                CenterAssignmentSelect::make('coordinatedCenters')
                    ->label('Assigned Centers')
                    ->helperText('This Center Coordinator can view only these centers. A center can have more than one coordinator.')
                    ->visible(fn ($get): bool => $get('role') === UserRole::CenterCoordinator->value),
                CenterAssignmentSelect::make('managedCenters')
                    ->visible(fn ($get): bool => $get('role') === UserRole::CenterManager->value),
                CenterAssignmentSelect::make('qaCenters')
                    ->label('Assigned Centers')
                    ->helperText('This QA Team user can inspect and verify only these centers. A QA Team user can be assigned more than one center.')
                    ->visible(fn ($get): bool => $get('role') === UserRole::QaTeam->value),
                CenterAssignmentSelect::make('financeCenters')
                    ->label('Assigned Centers')
                    ->helperText('This Finance Team user can record payments only for these centers. A center can have more than one Finance Team user.')
                    ->visible(fn ($get): bool => $get('role') === UserRole::FinanceTeam->value),
            ]),
            UserFormLayout::accountSettings([
                Toggle::make('is_active')->label('Active Account')->default(true),
                Toggle::make('must_change_password')->label('Must Change Password')->default(true),
                Toggle::make('device_registration_enabled')
                    ->label('Device Registration')
                    ->helperText(fn ($state): string => $state
                        ? 'ON – Device Registration Required'
                        : 'OFF – Device Registration Not Required')
                    ->default(true)
                    ->live()
                    ->onColor('success')
                    ->offColor('gray')
                    ->visible(fn (): bool => auth()->user()?->isAdmin() === true)
                    ->dehydrated(fn (): bool => auth()->user()?->isAdmin() === true),
                \Filament\Forms\Components\Checkbox::make('confirm_device_registration_change')
                    ->label('Confirm device registration setting')
                    ->helperText('Required when changing Device Registration ON/OFF.')
                    ->visible(fn (): bool => auth()->user()?->isAdmin() === true)
                    ->dehydrated(false),
                Toggle::make('allow_multiple_accounts')
                    ->label('Allow Multiple Accounts')
                    ->helperText(fn ($state): string => $state
                        ? 'ON – This Director may add the authorized Finance account on mobile.'
                        : 'OFF – Multiple-account login is disabled.')
                    ->default(false)
                    ->live()
                    ->onColor('success')
                    ->offColor('gray')
                    ->visible(fn ($get, ?User $record): bool => auth()->user()?->isAdmin() === true
                        && ($get('role') === UserRole::Director->value || $record?->isDirector() === true)
                        && \Illuminate\Support\Facades\Schema::hasColumn('users', 'allow_multiple_accounts'))
                    ->dehydrated(fn ($get, ?User $record): bool => auth()->user()?->isAdmin() === true
                        && ($get('role') === UserRole::Director->value || $record?->isDirector() === true)),
                Select::make('authorized_finance_user_id')
                    ->label('Authorized Finance Account')
                    ->helperText('Admin must explicitly choose the Finance account this Director may add. Maximum two accounts: this Director and one Finance account.')
                    ->options(fn (): array => User::query()
                        ->where('role', UserRole::FinanceTeam->value)
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->required(fn ($get): bool => (bool) $get('allow_multiple_accounts'))
                    ->visible(fn ($get, ?User $record): bool => auth()->user()?->isAdmin() === true
                        && (bool) $get('allow_multiple_accounts')
                        && ($get('role') === UserRole::Director->value || $record?->isDirector() === true)
                        && \Illuminate\Support\Facades\Schema::hasColumn('users', 'authorized_finance_user_id'))
                    ->dehydrated(fn ($get, ?User $record): bool => auth()->user()?->isAdmin() === true
                        && ($get('role') === UserRole::Director->value || $record?->isDirector() === true)),
            ]),
            ...SalaryFormFields::schema(false),
            ...BankAccountFields::schema(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $access = app(OrganizationAccessService::class);
        $user = auth()->user();

        return $table
            ->columns([
                \Filament\Tables\Columns\ImageColumn::make('profile_photo_path')
                    ->label('')
                    ->circular()
                    ->disk('public')
                    ->getStateUsing(fn (User $record): ?string => $record->employee?->profile_photo_path ?: $record->profile_photo_path)
                    ->defaultImageUrl(fn (User $record): string => 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><rect width="64" height="64" rx="32" fill="#15336B"/><text x="32" y="40" text-anchor="middle" fill="#fff" font-size="22" font-family="sans-serif">'.e(app(\App\Services\ProfilePhotoService::class)->initials($record->name)).'</text></svg>')),
                TextColumn::make('name')->searchable(),
                TextColumn::make('role')
                    ->label('Login Role')
                    ->formatStateUsing(fn (?string $state): string => UserRole::tryFromMixed($state)->label())
                    ->badge(),
                TextColumn::make('assigned_centers')
                    ->label('Center')
                    ->badge()
                    ->placeholder('—')
                    ->state(fn (User $record): array => $record->assignedCenterNames())
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return self::constrainUsersByCenterName($query, $search);
                    }),
                TextColumn::make('login_id')->label('Login ID')->searchable(),
                TextColumn::make('email')->toggleable(),
                IconColumn::make('is_active')->boolean()->label('Active'),
                TextColumn::make('device_registration_enabled')
                    ->label('Device Registration')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state === false
                        ? 'OFF – Device Registration Not Required'
                        : 'ON – Device Registration Required')
                    ->color(fn ($state): string => $state === false ? 'gray' : 'success')
                    ->visible(fn (): bool => auth()->user()?->isAdmin() === true),
                TextColumn::make('allow_multiple_accounts')
                    ->label('Multiple Accounts')
                    ->badge()
                    ->formatStateUsing(fn ($state, User $record): string => $record->isDirector() && $state === true
                        ? 'ON'
                        : 'OFF')
                    ->color(fn ($state, User $record): string => $record->isDirector() && $state === true ? 'success' : 'gray')
                    ->visible(fn (): bool => auth()->user()?->isAdmin() === true
                        && \Illuminate\Support\Facades\Schema::hasColumn('users', 'allow_multiple_accounts')),
            ])
            ->filters([
                SelectFilter::make('role')->options(function () use ($access, $user): array {
                    $options = [];
                    foreach ($user ? $access->visibleOrgUserRoles($user) : [] as $role) {
                        $options[$role] = UserRole::tryFromMixed($role)->label();
                    }

                    return $options;
                }),
                SelectFilter::make('center')
                    ->label('Center')
                    ->options(function () use ($access, $user): array {
                        if ($user === null) {
                            return [];
                        }

                        return app(AdminCenterContext::class)
                            ->scopeCenters($access->centerQuery($user), $user)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        $centerId = (int) ($data['value'] ?? 0);
                        if ($centerId < 1) {
                            return $query;
                        }

                        return self::constrainUsersByCenterId($query, $centerId);
                    })
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (User $record): bool => static::canEdit($record)),
                AdminUserSecurityActions::passwordManagement(),
                AdminUserSecurityActions::deviceRegistration(),
                DeleteAction::make()
                    ->visible(fn (User $record): bool => static::canDelete($record))
                    ->before(function (User $record): void {
                        $record->tokens()->delete();
                    }),
            ]);
    }

    public static function centerEmployeesQuery(User $user, int $centerId): Builder
    {
        return app(OrganizationAccessService::class)
            ->fieldEmployeeQuery($user)
            ->where('center_id', $centerId)
            ->with('center');
    }

    public static function findAuthorizedCenterEmployee(User $user, int $centerId, int $employeeId): ?Employee
    {
        if ($centerId < 1) {
            return null;
        }

        if ($user->isAdmin()) {
            $selected = app(AdminCenterContext::class)->idFor($user);

            if ($selected === null || $selected !== $centerId) {
                return null;
            }
        }

        $allowed = app(OrganizationAccessService::class)
            ->centerQuery($user)
            ->whereKey($centerId)
            ->exists();

        if (! $allowed) {
            return null;
        }

        return static::centerEmployeesQuery($user, $centerId)
            ->whereKey($employeeId)
            ->first();
    }

    public static function constrainUsersByCenterId(Builder $query, int $centerId): Builder
    {
        return $query
            ->where('role', '!=', UserRole::Director->value)
            ->where(function (Builder $inner) use ($centerId): void {
                $inner->whereHas('headedCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId))
                    ->orWhereHas('coordinatedCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId))
                    ->orWhereHas('managedCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId))
                    ->orWhereHas('financeCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId))
                    ->orWhereHas('employee', fn (Builder $employee) => $employee->where('center_id', $centerId));
            });
    }

    public static function constrainUsersByCenterName(Builder $query, string $search): Builder
    {
        $term = '%'.$search.'%';

        return $query->where(function (Builder $inner) use ($term): void {
            $inner->whereHas('headedCenters', fn (Builder $centers) => $centers->where('centers.name', 'like', $term))
                ->orWhereHas('directedCenters', fn (Builder $centers) => $centers->where('centers.name', 'like', $term))
                ->orWhereHas('coordinatedCenters', fn (Builder $centers) => $centers->where('centers.name', 'like', $term))
                ->orWhereHas('managedCenters', fn (Builder $centers) => $centers->where('centers.name', 'like', $term))
                ->orWhereHas('financeCenters', fn (Builder $centers) => $centers->where('centers.name', 'like', $term))
                ->orWhereHas('employee.center', fn (Builder $centers) => $centers->where('name', 'like', $term));
        });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrgUsers::route('/'),
            'create' => CreateOrgUser::route('/create'),
            'edit' => EditOrgUser::route('/{record}/edit'),
            'viewEmployee' => ViewCenterEmployee::route('/employee/{employee}'),
        ];
    }
}
