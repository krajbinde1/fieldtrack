<?php

use App\Models\Inspection;
use App\Models\InspectionAnswer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

function fail(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

$historical = Inspection::query()->where('reference_number', 'INS-000001')->first();
if (! $historical) {
    fail('INS-000001 is missing.');
}
$historicalAnswers = $historical->answers()->count();
$historicalScore = $historical->scores()->where('score_scope', 'overall_centre')->value('compliance_percentage');
if ($historicalAnswers !== 72) {
    fail('INS-000001 answer count changed before E2E.');
}

$login = function (string $loginId, string $password) {
    $user = User::query()->where('login_id', $loginId)->first();
    $deviceId = filled($user?->active_mobile_device_id) ? (string) $user->active_mobile_device_id : 'e2e-'.$loginId;
    $response = Illuminate\Support\Facades\Http::acceptJson()->post('http://127.0.0.1:8000/api/login', [
        'login_id' => $loginId,
        'password' => $password,
        'device_id' => $deviceId,
    ]);
    if (! $response->successful()) {
        fail('Login failed for '.$loginId.' HTTP '.$response->status());
    }
    $token = $response->json('token') ?? $response->json('data.token');
    if (! is_string($token) || $token === '') {
        fail('Login token missing for '.$loginId);
    }

    return $token;
};

$passwords = [
    'centermgr' => 'CenterMgr@123',
    'fielddirector' => 'Director@123',
    'centercoord' => 'Coordinator@123',
    'projecthead' => 'ProjectHead@123',
];

$cmToken = $login('centermgr', $passwords['centermgr']);
$cm = Illuminate\Support\Facades\Http::acceptJson()->withToken($cmToken);

$dashboard = $cm->get('http://127.0.0.1:8000/api/inspections/dashboard');
if (! $dashboard->successful()) {
    fail('Center Manager dashboard failed HTTP '.$dashboard->status());
}
$centres = collect($dashboard->json('data.centres') ?? []);
$demo = $centres->firstWhere('id', 1);
if (! $demo) {
    fail('Center Manager cannot see Demo Center.');
}
if (($dashboard->json('data.permissions.can_inspect') ?? false) !== true) {
    fail('Center Manager dashboard permissions.can_inspect is false.');
}
if (($demo['can_start'] ?? false) !== true && ($demo['can_continue'] ?? false) !== true) {
    fail('Center Manager cannot start or continue Demo Center inspection.');
}

$unauthorised = $cm->get('http://127.0.0.1:8000/api/inspections/centres/2');
if ($unauthorised->status() !== 403) {
    fail('Center Manager was not blocked from Other Center. HTTP '.$unauthorised->status());
}

$detail = $cm->get('http://127.0.0.1:8000/api/inspections/centres/1');
if (! $detail->successful()) {
    fail('Centre detail failed HTTP '.$detail->status());
}

$inspectionId = $demo['draft_inspection_id'] ?? null;
if (! $inspectionId) {
    $start = $cm->post('http://127.0.0.1:8000/api/inspections', [
        'center_id' => 1,
        'scope' => 'full_centre',
        'idempotency_key' => 'e2e-cm-demo-'.now()->format('YmdHis'),
    ]);
    if ($start->status() !== 201) {
        fail('Start inspection failed HTTP '.$start->status().' '.$start->json('message'));
    }
    $inspectionId = $start->json('data.inspection.id');
}

$show = $cm->get('http://127.0.0.1:8000/api/inspections/'.$inspectionId);
if (! $show->successful()) {
    fail('Show inspection failed HTTP '.$show->status());
}
$answers = collect($show->json('data.answers') ?? []);
$uniqueCodes = $answers->pluck('code')->unique()->count();
$documents = collect($show->json('data.documents') ?? []);
$staff = collect($show->json('data.staff') ?? []);
$responsibleId = (int) ($staff->first()['id'] ?? User::query()->where('login_id', 'centermgr')->value('id'));

$tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inspection-e2e.jpg';
$image = imagecreatetruecolor(40, 40);
imagejpeg($image, $tmp);
imagedestroy($image);

$firstNc = true;
foreach ($answers as $answer) {
    if (($answer['status'] ?? '') !== 'not_verified') {
        continue;
    }
    $payload = [
        'answer_id' => $answer['id'],
        'status' => 'compliant',
        'remarks_mr' => 'पडताळणी पूर्ण',
    ];
    if ($firstNc) {
        $payload = [
            'answer_id' => $answer['id'],
            'status' => 'non_compliant',
            'remarks_mr' => 'ब्रँडिंग अपूर्ण आहे',
            'observation_mr' => 'ब्रँडिंग अपूर्ण आहे',
            'corrective_action_mr' => 'ब्रँडिंग पूर्ण करावे',
            'responsible_user_id' => $responsibleId,
            'corrective_due_date' => now()->addDays(7)->toDateString(),
        ];
        $firstNc = false;
    }
    $saved = $cm->post('http://127.0.0.1:8000/api/inspections/'.$inspectionId.'/answers', $payload);
    if (! $saved->successful()) {
        fail('Save answer failed for '.$answer['code'].' HTTP '.$saved->status().' '.json_encode($saved->json('errors') ?? $saved->json('message')));
    }
}

$evidence = $cm->attach('file', file_get_contents($tmp), 'proof.jpg')->post('http://127.0.0.1:8000/api/inspections/'.$inspectionId.'/evidence', [
    'answer_id' => $answers->first()['id'] ?? null,
]);
if (! $evidence->successful()) {
    fail('Evidence upload failed HTTP '.$evidence->status());
}

foreach ($documents as $document) {
    if (in_array($document['status'] ?? '', ['not_applicable', 'not_yet_due'], true)) {
        continue;
    }
    $savedDoc = $cm->post('http://127.0.0.1:8000/api/inspections/'.$inspectionId.'/documents', [
        'verification_id' => $document['id'],
        'status' => 'compliant',
        'remarks_mr' => 'दस्तऐवज पडताळले',
    ]);
    if (! $savedDoc->successful()) {
        fail('Document verification failed for '.$document['code'].' HTTP '.$savedDoc->status());
    }
}

$submit = $cm->post('http://127.0.0.1:8000/api/inspections/'.$inspectionId.'/submit');
if (! $submit->successful()) {
    fail('Submit failed HTTP '.$submit->status().' '.json_encode($submit->json('errors') ?? $submit->json('message')));
}

$scorecard = $cm->get('http://127.0.0.1:8000/api/inspections/'.$inspectionId);
$pdf = $cm->get('http://127.0.0.1:8000/api/inspections/'.$inspectionId.'/pdf');
if (! $pdf->successful() || ! str_starts_with((string) $pdf->header('Content-Type'), 'application/pdf')) {
    fail('PDF download failed HTTP '.$pdf->status());
}
$pdfPath = storage_path('app/e2e-center-manager-inspection.pdf');
file_put_contents($pdfPath, $pdf->body());

$history = $cm->get('http://127.0.0.1:8000/api/inspections/history?center_id=1');
$actions = $cm->get('http://127.0.0.1:8000/api/inspections/corrective-actions?center_id=1');

$roleChecks = [];
foreach (['fielddirector', 'centercoord', 'projecthead'] as $loginId) {
    try {
        $token = $login($loginId, $passwords[$loginId]);
        $client = Illuminate\Support\Facades\Http::acceptJson()->withToken($token);
        $ok = $client->get('http://127.0.0.1:8000/api/inspections/centres/1');
        $blocked = $client->get('http://127.0.0.1:8000/api/inspections/centres/2');
        $roleChecks[$loginId] = [
            'assigned_http' => $ok->status(),
            'can_inspect' => $ok->json('data.permissions.can_inspect'),
            'other_http' => $blocked->status(),
        ];
    } catch (Throwable $e) {
        $roleChecks[$loginId] = ['error' => $e->getMessage()];
    }
}

$historical->refresh();
$result = [
    'center_manager_can_inspect' => true,
    'demo_can_start_before' => $demo['can_start'] ?? null,
    'demo_can_continue_before' => $demo['can_continue'] ?? null,
    'unauthorised_other_center_http' => $unauthorised->status(),
    'inspection_id' => $inspectionId,
    'reference_number' => $scorecard->json('data.inspection.reference_number'),
    'inspector_name' => $scorecard->json('data.inspection.inspector_name'),
    'inspector_role' => $scorecard->json('data.inspection.inspector_designation'),
    'unique_parameter_codes' => $uniqueCodes,
    'answer_units' => $answers->count(),
    'document_rows' => $documents->count(),
    'document_types' => $documents->pluck('code')->unique()->count(),
    'overall' => $scorecard->json('data.scores.overall.display'),
    'common' => $scorecard->json('data.scores.common.display'),
    'sections' => count($scorecard->json('data.scores.sections') ?? []),
    'corrective_actions' => count($scorecard->json('data.corrective_actions') ?? []),
    'history_count' => count($history->json('data') ?? []),
    'corrective_list_count' => count($actions->json('data') ?? []),
    'pdf_bytes' => filesize($pdfPath),
    'pdf_path' => $pdfPath,
    'ins_000001_answers' => $historical->answers()->count(),
    'ins_000001_score' => $historical->scores()->where('score_scope', 'overall_centre')->value('compliance_percentage'),
    'ins_000001_unchanged' => $historical->answers()->count() === 72 && (string) $historicalScore === (string) $historical->scores()->where('score_scope', 'overall_centre')->value('compliance_percentage'),
    'role_checks' => $roleChecks,
];

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
