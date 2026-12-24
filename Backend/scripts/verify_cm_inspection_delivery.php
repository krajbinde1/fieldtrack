<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Inspection;
use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use App\Services\Inspection\InspectionPdfService;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;

$ins1 = Inspection::query()->where('reference_number', 'INS-000001')->firstOrFail();
$ins4 = Inspection::query()->where('reference_number', 'INS-000004')->firstOrFail();
$latest = Inspection::query()->latest('id')->first();

$pdf = app(InspectionPdfService::class)->download($ins4);
file_put_contents(storage_path('app/e2e-center-manager-inspection.pdf'), $pdf->getContent());

$access = app(InspectionAccessService::class);
$roles = [];
foreach (['centermgr', 'fielddirector', 'centercoord', 'projecthead', 'admin'] as $loginId) {
    $user = User::query()->where('login_id', $loginId)->first();
    if (! $user) {
        $roles[$loginId] = ['found' => false];
        continue;
    }
    $roles[$loginId] = [
        'found' => true,
        'role' => $user->role,
        'active' => (bool) $user->is_active,
        'can_inspect' => $access->canInspect($user),
        'can_review_ca' => $access->canReviewCorrectiveAction($user),
        'centres' => $access->centerQuery($user)->pluck('id')->all(),
    ];
}

$http = [];
$cm = User::query()->where('login_id', 'centermgr')->first();
if ($cm) {
    Sanctum::actingAs($cm);
    $http['cm_dashboard'] = app()->handle(Request::create('/api/inspections/dashboard', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']))->getStatusCode();
    $http['cm_other_centre'] = app()->handle(Request::create('/api/inspections/centres/2', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']))->getStatusCode();
    $http['cm_own_centre'] = app()->handle(Request::create('/api/inspections/centres/1', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']))->getStatusCode();
}

foreach (['fielddirector' => 1, 'centercoord' => 1, 'projecthead' => 1] as $loginId => $centreId) {
    $user = User::query()->where('login_id', $loginId)->first();
    if (! $user) {
        $http[$loginId] = 'missing';
        continue;
    }
    Sanctum::actingAs($user);
    $http[$loginId.'_assigned'] = app()->handle(Request::create('/api/inspections/centres/'.$centreId, 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']))->getStatusCode();
    $http[$loginId.'_other'] = app()->handle(Request::create('/api/inspections/centres/2', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']))->getStatusCode();
}

echo json_encode([
    'ins000001' => [
        'answers' => $ins1->answers()->count(),
        'status' => $ins1->status,
        'overall' => $ins1->scores()->where('score_scope', 'overall_centre')->value('compliance_percentage'),
    ],
    'ins000004' => [
        'id' => $ins4->id,
        'status' => $ins4->status,
        'answers' => $ins4->answers()->count(),
        'unique_codes' => $ins4->answers()->with('parameter')->get()->pluck('parameter.code')->unique()->count(),
        'documents' => $ins4->documentVerifications()->count(),
        'corrective_actions' => $ins4->correctiveActions()->count(),
        'inspector' => $ins4->inspector?->name,
        'role' => $ins4->inspector_designation,
        'overall' => $ins4->scores()->where('score_scope', 'overall_centre')->value('compliance_percentage'),
        'scope' => $ins4->scope,
    ],
    'latest' => [
        'reference' => $latest?->reference_number,
        'status' => $latest?->status,
        'answers' => $latest?->answers()->count(),
    ],
    'pdf_bytes' => filesize(storage_path('app/e2e-center-manager-inspection.pdf')),
    'roles' => $roles,
    'http' => $http,
], JSON_PRETTY_PRINT), PHP_EOL;
