<?php

namespace App\Filament\Support;

use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

final class UserFormLayout
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->extraAttributes([
                'class' => 'sn-user-form',
                'autocomplete' => 'off',
            ]);
    }

    public static function styles(): View
    {
        return View::make('filament.partials.skillnexus-user-form-theme')
            ->columnSpanFull();
    }

    /**
     * @param  array<int, mixed>  $fields
     */
    public static function personalInformation(array $fields): Section
    {
        return Section::make('Personal Information')
            ->description('Identity details used across SkillNexus ERP.')
            ->icon(Heroicon::OutlinedUser)
            ->schema($fields)
            ->columns(2)
            ->extraAttributes(['class' => 'sn-user-form-section']);
    }

    /**
     * @param  array<int, mixed>  $fields
     */
    public static function loginAccess(array $fields): Section
    {
        return Section::make('Login & Access Information')
            ->description('Role, credentials, and center access for this account.')
            ->icon(Heroicon::OutlinedKey)
            ->schema($fields)
            ->columns(2)
            ->extraAttributes(['class' => 'sn-user-form-section']);
    }

    /**
     * @param  array<int, mixed>  $fields
     */
    public static function accountSettings(array $fields): Section
    {
        return Section::make('Account Settings')
            ->description('Control whether this account can sign in and whether a password change is required.')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->schema($fields)
            ->columns(2)
            ->compact()
            ->extraAttributes(['class' => 'sn-user-form-section sn-user-form-account']);
    }

    /**
     * @param  array<int, mixed>  $fields
     */
    public static function organization(array $fields): Section
    {
        return Section::make('Organization')
            ->description('Linked automatically from the Center Manager assignment.')
            ->icon(Heroicon::OutlinedBuildingOffice2)
            ->schema($fields)
            ->columns(2)
            ->collapsed()
            ->extraAttributes(['class' => 'sn-user-form-section']);
    }
}
