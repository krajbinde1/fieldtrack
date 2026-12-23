<?php

use App\Models\Center;
use App\Models\Inspection;
use App\Models\InspectionAnswer;
use App\Models\InspectionBatch;
use App\Models\User;
use App\Services\Inspection\InspectionMasterService;
use App\Services\Inspection\InspectionPdfService;
use App\Services\Inspection\InspectionService;
use App\Services\OrganizationAccessService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

app(InspectionMasterService::class)->ensureSeeded();
$access = app(OrganizationAccessService::class);

$inspector = null;
$center = null;
foreach (User::query()->whereIn('role', ['director', 'project_head', 'center_coordinator'])->get() as $user) {
    $ids = $access->visibleCenterIds($user);
    $query = Center::query()->with('scheme');
    if (is_array($ids)) {
        $query->whereIn('id', $ids);
    }
    $found = $query->first();
    if ($found instanceof Center) {
        $inspector = $user;
        $center = $found;
        break;
    }
}

if (! $inspector instanceof User || ! $center instanceof Center) {
    fwrite(STDERR, "No authorised inspector/centre pair found for sample PDF.\n");
    exit(1);
}

$center->scheme?->forceFill([
    'scheme_version' => $center->scheme->scheme_version ?: 'DDU-GKY 2.0',
    'commenced_on' => $center->scheme->commenced_on ?: '2025-04-15',
])->save();
$center->forceFill([
    'centre_stage' => $center->centre_stage ?: 'newly_started_centre',
    'residential_type' => $center->residential_type ?: 'non_residential',
])->save();

InspectionBatch::query()->firstOrCreate(
    ['center_id' => $center->id, 'name' => 'Batch 001'],
    [
        'scheme_id' => $center->scheme_id,
        'batch_number' => '001',
        'trade_name' => 'Assistant Electrician',
        'qp_code' => 'ELE/Q0102',
        'start_date' => now()->toDateString(),
        'batch_stage' => 'ongoing_classroom_practical',
        'has_ojt' => false,
        'candidate_strength' => 30,
        'is_active' => true,
    ],
);

$inspection = Inspection::query()->where('center_id', $center->id)->latest('id')->first();
if (! $inspection instanceof Inspection) {
    $inspection = app(InspectionService::class)->start($inspector, [
        'center_id' => $center->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
        'idempotency_key' => 'sample-pdf-1',
    ]);
}

foreach (InspectionAnswer::query()->where('inspection_id', $inspection->id)->get() as $answer) {
    if ($answer->status === 'not_verified') {
        $answer->forceFill(['status' => 'compliant', 'remarks_mr' => 'नमुना पडताळणी'])->save();
    }
}
if ($inspection->status !== 'submitted') {
    app(InspectionService::class)->submit($inspector, $inspection->fresh());
}

$response = app(InspectionPdfService::class)->download($inspection->fresh(), 'centre');
$target = storage_path('app/sample-inspection-report.pdf');
file_put_contents($target, $response->getContent());
echo $target.PHP_EOL;
