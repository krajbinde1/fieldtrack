<?php

namespace App\Http\Controllers;

use App\Support\BrandAssets;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BrandAssetController extends Controller
{
    public function sidebarLogo(): BinaryFileResponse
    {
        return $this->png(BrandAssets::sidebarLogoPath(), 'skillnexus-logo-sidebar.png');
    }

    public function sidebarMark(): BinaryFileResponse
    {
        return $this->png(BrandAssets::sidebarMarkPath(), 'skillnexus-mark-sidebar.png');
    }

    private function png(string $path, string $filename): BinaryFileResponse
    {
        abort_unless(is_file($path) && is_readable($path), 404);

        return response()->file($path, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
