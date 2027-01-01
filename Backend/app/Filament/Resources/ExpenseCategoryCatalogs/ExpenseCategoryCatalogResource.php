<?php

namespace App\Filament\Resources\ExpenseCategoryCatalogs;

use App\Enums\ExpenseClassification;
use App\Filament\Resources\ExpenseCategoryCatalogs\Pages\ListExpenseCategoryCatalogs;
use App\Models\ExpenseCategoryCatalog;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ExpenseCategoryCatalogResource extends Resource
{
    protected static ?string $model = ExpenseCategoryCatalog::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance Management';

    protected static ?int $navigationSort = 6;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $navigationLabel = 'Expense Categories';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->isAdmin() || $user?->isDirector());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->required()->maxLength(64)->unique(ignoreRecord: true),
            TextInput::make('label')->required()->maxLength(120),
            Select::make('classification')
                ->options(collect(ExpenseClassification::cases())->mapWithKeys(
                    fn (ExpenseClassification $c) => [$c->value => $c->label()],
                )->all())
                ->required(),
            TextInput::make('sort_order')->numeric()->default(0),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->searchable()->sortable(),
                TextColumn::make('code')->toggleable(),
                TextColumn::make('classification')
                    ->formatStateUsing(fn ($state) => $state instanceof ExpenseClassification ? $state->label() : (string) $state),
                TextColumn::make('sort_order')->sortable(),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->filters([
                SelectFilter::make('classification')
                    ->options(collect(ExpenseClassification::cases())->mapWithKeys(
                        fn (ExpenseClassification $c) => [$c->value => $c->label()],
                    )->all()),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->defaultSort('sort_order');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExpenseCategoryCatalogs::route('/'),
        ];
    }
}