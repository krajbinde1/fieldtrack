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
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(5120)
            ->disk('public')
            ->directory('employees/profile-photos')
            ->visibility('public')
            ->nullable()
            ->imagePreviewHeight('96')
            ->panelLayout('compact circle')
            ->idleLabel('Upload photo')
            ->extraAttributes(['class' => 'sn-user-photo-upload'])
            ->helperText('JPG, JPEG, PNG or WEBP, up to 5 MB. Upload, replace, or remove the photo. A default user icon is shown until a photo is saved.')
            ->columnSpanFull();
    }
}
