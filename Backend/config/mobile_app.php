<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mobile APK version (in-app update)
    |--------------------------------------------------------------------------
    |
    | Fallback for GET /api/app-version until Admin saves App Update Settings.
    | After a row exists in mobile_app_settings, the API uses the database.
    |
    | latest_build is the source of truth. Increment it for every APK you
    | upload to /apk/skillnexus-latest.apk. The legacy /apk/paramfieldtrack-latest.apk URL remains available.
    |
    | After each release:
    | 1. Set Flutter pubspec.yaml version AND +build number
    | 2. Build skillnexus-latest.apk
    | 3. Admin Web → App Update Settings → upload skillnexus-latest.apk, save version + build
    |
    | latest_build must match the uploaded APK's build, or installed copies
    | of that APK will keep seeing themselves as outdated.
    |
    */

    'latest_version' => env('MOBILE_APP_LATEST_VERSION', '1.0.4'),

    'latest_build' => (int) env('MOBILE_APP_LATEST_BUILD', 5),

    'apk_url' => env('MOBILE_APP_APK_URL'),

    'force_update' => filter_var(env('MOBILE_APP_FORCE_UPDATE', false), FILTER_VALIDATE_BOOLEAN),

    'message' => env(
        'MOBILE_APP_UPDATE_MESSAGE',
        'A new version of SkillNexus is available. Please update to continue.',
    ),

    /*
    | When set, GET /apk/skillnexus-latest.apk and the legacy APK URL only serve the
    | canonical file if its SHA-256 matches.
    | Leave empty in local/testing to allow small fixture APKs.
    */
    'expected_apk_sha256' => env('MOBILE_APP_EXPECTED_APK_SHA256', ''),

    'expected_apk_size' => (int) env('MOBILE_APP_EXPECTED_APK_SIZE', 0),

];
