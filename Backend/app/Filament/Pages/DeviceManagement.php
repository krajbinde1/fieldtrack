<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Models\Center;
use App\Models\User;
use App\Services\Auth\MobileSessionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DeviceManagement extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Device Management';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static ?string $title = 'Device Management';

    protected static ?string $slug = 'device-management';

    protected string $view = 'filament.pages.device-management';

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
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                User::query()
                    ->with([
                        'employee.center',
                        'employee.assignedCenters',
                        'directedCenters',
                        'headedCenters',
                        'coordinatedCenters',
                        'managedCenters',
                        'financeCenters',
                        'centerLogin',
                    ])
                    ->whereIn('role', UserRole::deviceManagementValues())
            )
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Full name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('login_id')
                    ->label('Login ID')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('role')
                    ->label('Role')
                    ->formatStateUsing(fn (?string $state, User $record): string => $record->deviceManagementRoleLabel())
                    ->sortable(),
                TextColumn::make('mobile_number')
                    ->label('Mobile number')
                    ->state(fn (User $record): string => $record->mobileNumber() ?? '—')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $term = '%'.$search.'%';

                        return $query->where(function (Builder $inner) use ($term): void {
                            $inner->where('login_id', 'like', $term)
                                ->orWhereHas('employee', fn (Builder $employee) => $employee->where('mobile', 'like', $term));
                        });
                    }),
                TextColumn::make('assigned_centers')
                    ->label('Assigned centers')
                    ->state(function (User $record): string {
                        $names = $record->assignedCenterNames();

                        return $names === [] ? '—' : implode(', ', $names);
                    })
                    ->wrap(),
                TextColumn::make('active_mobile_device_id')
                    ->label('Registered device ID')
                    ->placeholder('Not registered')
                    ->copyable()
                    ->wrap(),
                TextColumn::make('device_status')
                    ->label('Device registration status')
                    ->state(fn (User $record): string => $record->hasRegisteredMobileDevice() ? 'Registered' : 'Not registered')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Registered' ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Role')
                    ->options(UserRole::deviceManagementOptions()),
                SelectFilter::make('center')
                    ->label('Center')
                    ->options(fn (): array => Center::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->preload()
                    ->query(function (Builder $query, array $data): Builder {
                        $centerId = (int) ($data['value'] ?? 0);
                        if ($centerId < 1) {
                            return $query;
                        }

                        return $query->where(function (Builder $inner) use ($centerId): void {
                            $inner->whereHas('directedCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId))
                                ->orWhereHas('headedCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId))
                                ->orWhereHas('coordinatedCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId))
                                ->orWhereHas('managedCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId))
                                ->orWhereHas('financeCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId))
                                ->orWhereHas('centerLogin', fn (Builder $center) => $center->whereKey($centerId))
                                ->orWhereHas('employee', function (Builder $employee) use ($centerId): void {
                                    $employee->where('center_id', $centerId)
                                        ->orWhereHas('assignedCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId));
                                });
                        });
                    }),
                SelectFilter::make('device_status')
                    ->label('Device Registration Status')
                    ->options([
                        'registered' => 'Registered',
                        'not_registered' => 'Not registered',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'registered' => $query->whereNotNull('active_mobile_device_id')->where('active_mobile_device_id', '!=', ''),
                            'not_registered' => $query->where(function (Builder $inner): void {
                                $inner->whereNull('active_mobile_device_id')
                                    ->orWhere('active_mobile_device_id', '');
                            }),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                Action::make('resetDevice')
                    ->label('Reset Device')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Reset Device')
                    ->modalDescription('This signs the current device out. The next successful mobile login will register the new device automatically.')
                    ->modalSubmitActionLabel('Reset Device')
                    ->visible(fn (User $record): bool => auth()->user()?->isAdmin() === true && $record->hasRegisteredMobileDevice())
                    ->authorize(fn (): bool => auth()->user()?->isAdmin() === true)
                    ->action(function (User $record): void {
                        abort_unless(auth()->user()?->isAdmin() === true, 403);
                        abort_unless(in_array($record->role, UserRole::deviceManagementValues(), true), 403);

                        app(MobileSessionService::class)->resetDevice($record, auth()->user());

                        Notification::make()
                            ->title('Device reset')
                            ->body('The next mobile login will register a new device.')
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
