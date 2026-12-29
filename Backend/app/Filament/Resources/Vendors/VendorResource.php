<?php

namespace App\Filament\Resources\Vendors;

use App\Filament\Resources\Vendors\Pages\CreateVendor;
use App\Filament\Resources\Vendors\Pages\EditVendor;
use App\Filament\Resources\Vendors\Pages\ListVendors;
use App\Models\Vendor;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class VendorResource extends Resource
{
    protected static ?string $model = Vendor::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance & Expenses';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $navigationLabel = 'Vendors';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->isAdmin() || $user?->isDirector() || $user?->isFinanceTeam());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public static function form(Schema $schema): Schema
    {
        $user = auth()->user();
        $showBank = (bool) ($user?->isAdmin() || $user?->isFinanceTeam());

        $components = [
            TextInput::make('name')->label('Vendor / Company Name')->required()->maxLength(190),
            TextInput::make('contact_person')->maxLength(120),
            TextInput::make('mobile')->tel()->maxLength(20),
            TextInput::make('email')->email()->maxLength(190),
            Textarea::make('address')->columnSpanFull(),
            TextInput::make('gstin')->maxLength(20),
            TextInput::make('pan')->maxLength(12),
            Toggle::make('is_active')->label('Active')->default(true),
            Select::make('centers')
                ->relationship('centers', 'name')
                ->multiple()
                ->required()
                ->searchable()
                ->preload()
                ->columnSpanFull(),
        ];

        if ($showBank) {
            $components = array_merge($components, [
                TextInput::make('bank_account_holder')->maxLength(190),
                TextInput::make('bank_name')->maxLength(190),
                TextInput::make('bank_account_number')->maxLength(40),
                TextInput::make('bank_ifsc')->label('IFSC')->maxLength(16),
            ]);
        }

        return $schema->components($components)->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('contact_person')->toggleable(),
                TextColumn::make('mobile')->toggleable(),
                TextColumn::make('gstin')->label('GSTIN')->toggleable(),
                TextColumn::make('centers.name')->label('Centers')->badge()->limitList(3),
                IconColumn::make('is_active')->boolean()->label('Active'),
                TextColumn::make('updated_at')->dateTime('d M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVendors::route('/'),
            'create' => CreateVendor::route('/create'),
            'edit' => EditVendor::route('/{record}/edit'),
        ];
    }
}