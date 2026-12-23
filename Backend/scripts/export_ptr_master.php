<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$master = App\Support\Inspection\PreTrainingCatalog::master();
$path = __DIR__.'/../resources/inspection/pre_training_readiness_master.json';
file_put_contents($path, json_encode($master, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

echo 'Wrote '.count($master['parameters']).' parameters to '.$path.PHP_EOL;