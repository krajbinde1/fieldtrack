<?php

declare(strict_types=1);

$app = require __DIR__.'/bootstrap_mysql.php';

$jobFile = $argv[1] ?? '';
$readyFile = $argv[2] ?? '';
$goFile = $argv[3] ?? '';
$resultFile = $argv[4] ?? '';

if ($jobFile === '' || ! is_file($jobFile)) {
    fwrite(STDERR, "Missing worker job file.\n");
    exit(2);
}

$job = json_decode((string) file_get_contents($jobFile), true);
if (! is_array($job)) {
    fwrite(STDERR, "Worker job file is invalid.\n");
    exit(2);
}

file_put_contents($readyFile, (string) getmypid());

$deadline = microtime(true) + 30;
while (! is_file($goFile)) {
    if (microtime(true) > $deadline) {
        file_put_contents($resultFile, json_encode([
            'ok' => false,
            'status' => 0,
            'error' => 'Timed out waiting for the start barrier.',
        ]));
        exit(1);
    }
    usleep(1000);
}

$started = microtime(true);
$payload = $job['payload'];
$request = Illuminate\Http\Request::create(
    '/api/interest/adjustments',
    'POST',
    $payload,
    [],
    [],
    [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$job['token'],
        'CONTENT_TYPE' => 'application/json',
    ],
    json_encode($payload),
);

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);
$finished = microtime(true);

$body = json_decode($response->getContent() ?: 'null', true);
file_put_contents($resultFile, json_encode([
    'ok' => $response->getStatusCode() >= 200 && $response->getStatusCode() < 300,
    'status' => $response->getStatusCode(),
    'started' => $started,
    'finished' => $finished,
    'pid' => getmypid(),
    'body' => $body,
], JSON_PRETTY_PRINT));

exit(0);
