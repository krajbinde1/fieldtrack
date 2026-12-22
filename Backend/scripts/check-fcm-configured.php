<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$client = app(App\Services\Notifications\FcmHttpClient::class);
echo $client->isConfigured() ? "FCM_CONFIGURED=yes\n" : "FCM_CONFIGURED=no\n";
echo 'credentials_path='.(config('firebase.credentials') ?: '(empty)')."\n";
echo 'firebase_enabled='.(config('firebase.enabled') ? 'true' : 'false')."\n";