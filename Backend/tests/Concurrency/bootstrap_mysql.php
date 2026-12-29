<?php

declare(strict_types=1);

$database = 'skillnexus_income_concurrency';

foreach ([
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'mysql',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_DATABASE' => $database,
    'DB_USERNAME' => 'root',
    'DB_PASSWORD' => '',
    'DB_URL' => '',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if ((string) config('database.default') !== 'mysql' || (string) config('database.connections.mysql.database') !== $database) {
    fwrite(STDERR, "Concurrency runner refused to use a database other than {$database}.\n");
    exit(2);
}

return $app;
