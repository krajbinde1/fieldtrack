<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$pdf = Barryvdh\DomPDF\Facade\Pdf::loadView('student-batch.report', [
    'rows' => [
        ['Student', 'Centre', 'Batch', 'Status'],
        ['Sample Student', 'Center A', 'Batch 01', 'active'],
    ],
    'title' => 'Student Report',
])->setPaper('a4');
$pdf->save(storage_path('app/student-report-preview.pdf'));

$asset = Barryvdh\DomPDF\Facade\Pdf::loadView('assets.report', [
    'rows' => [
        ['Metric', 'Value'],
        ['total_units', 1],
        ['working', 1],
        ['allocated', 0],
    ],
    'title' => 'Asset Register',
])->setPaper('a4');
$asset->save(storage_path('app/asset-register-preview.pdf'));

echo file_exists(storage_path('app/student-report-preview.pdf')) && file_exists(storage_path('app/asset-register-preview.pdf'))
    ? 'pdf-ok'
    : 'pdf-missing';
