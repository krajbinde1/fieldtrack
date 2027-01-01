<?php

namespace App\Http\Controllers;

use App\Services\MobileApp\MobileAppVersionService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LatestApkController extends Controller
{
    public function __invoke(MobileAppVersionService $settings): BinaryFileResponse
    {
        abort_unless($settings->apkFileReady(), 404, 'Latest APK has not been uploaded yet.');

        $path = $settings->latestApkAbsolutePath();
        abort_unless(is_file($path) && is_readable($path), 404, 'Latest APK has not been uploaded yet.');

        $filename = basename(request()->path()) === 'paramfieldtrack-latest.apk'
            ? 'paramfieldtrack-latest.apk'
            : 'skillnexus-latest.apk';

        return response()->file($path, [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
