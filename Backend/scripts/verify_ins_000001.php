<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$inspection = App\Models\Inspection::query()->where('reference_number', 'INS-000001')->first();
if (! $inspection) {
    fwrite(STDERR, "INS-000001 missing\n");
    exit(1);
}

echo json_encode([
    'id' => $inspection->id,
    'status' => $inspection->status,
    'answers' => $inspection->answers()->count(),
    'scores' => $inspection->scores()->get(['score_scope', 'compliance_percentage', 'applicable_count', 'compliant_count'])->toArray(),
    'submitted_at' => (string) $inspection->submitted_at,
    'latest' => App\Models\Inspection::query()->latest('id')->value('reference_number'),
], JSON_PRETTY_PRINT), PHP_EOL;
