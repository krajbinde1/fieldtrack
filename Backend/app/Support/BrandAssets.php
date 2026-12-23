<?php

namespace App\Support;

final class BrandAssets
{
    public const SIDEBAR_LOGO = 'skillnexus-logo-sidebar.png';

    public const SIDEBAR_MARK = 'skillnexus-mark-sidebar.png';

    public const LOGIN_LOGO = 'skillnexus-logo.png';

    public static function sidebarLogoPath(): string
    {
        return self::resolve(self::SIDEBAR_LOGO, invertWordmark: true);
    }

    public static function sidebarMarkPath(): string
    {
        return self::resolve(self::SIDEBAR_MARK, invertWordmark: false);
    }

    public static function sidebarLogoUrl(): string
    {
        return self::url(self::SIDEBAR_LOGO, self::sidebarLogoPath());
    }

    public static function sidebarMarkUrl(): string
    {
        return self::url(self::SIDEBAR_MARK, self::sidebarMarkPath());
    }

    private static function url(string $filename, string $path): string
    {
        $url = asset('brand/'.$filename);
        if (is_file($path)) {
            $url .= '?v='.filemtime($path);
        }

        return $url;
    }

    private static function resolve(string $filename, bool $invertWordmark): string
    {
        foreach ([resource_path('brand/'.$filename), public_path('brand/'.$filename)] as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                return $candidate;
            }
        }

        $generated = storage_path('app/brand/'.$filename);
        if (is_file($generated) && is_readable($generated)) {
            return $generated;
        }

        self::generateTransparentFromLoginLogo($generated, $invertWordmark);

        return $generated;
    }

    private static function generateTransparentFromLoginLogo(string $destination, bool $invertWordmark): void
    {
        $source = public_path('brand/'.self::LOGIN_LOGO);
        abort_unless(is_file($source) && function_exists('imagecreatefrompng'), 404);

        $image = @imagecreatefrompng($source);
        abort_unless($image !== false, 404);

        imagealphablending($image, false);
        imagesavealpha($image, true);

        $width = imagesx($image);
        $height = imagesy($image);

        for ($x = 0; $x < $width; $x++) {
            for ($y = 0; $y < $height; $y++) {
                $rgba = imagecolorat($image, $x, $y);
                $alpha = ($rgba & 0x7F000000) >> 24;
                $red = ($rgba >> 16) & 0xFF;
                $green = ($rgba >> 8) & 0xFF;
                $blue = $rgba & 0xFF;

                if ($red >= 245 && $green >= 245 && $blue >= 245) {
                    imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, 0, 0, 0, 127));

                    continue;
                }

                if ($invertWordmark && $red < 50 && $green < 70 && $blue < 120) {
                    imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, 255, 255, 255, $alpha));
                }
            }
        }

        $directory = dirname($destination);
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        imagepng($image, $destination);
        imagedestroy($image);
    }
}
