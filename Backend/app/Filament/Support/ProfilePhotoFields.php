<?php

namespace App\Filament\Support;

use Filament\Forms\Components\FileUpload;

final class ProfilePhotoFields
{
    public static function upload(string $name = 'profile_photo_path'): FileUpload
    {
        return FileUpload::make($name)
            ->label('Profile Photo')
            ->image()
            ->avatar()
            ->imageEditor()
            ->circleCropper()
            ->imageEditorAspectRatios(['1:1'])
            ->acceptedFileTypes(['image/jpeg', 'image/png'])
            ->maxSize(5120)
            ->disk('public')
            ->directory('employees/profile-photos')
            ->visibility('public')
            ->nullable()
            ->helperText('Optional. JPG, JPEG or PNG, up to 5 MB. The preview is cropped to a square avatar.');
    }
}
