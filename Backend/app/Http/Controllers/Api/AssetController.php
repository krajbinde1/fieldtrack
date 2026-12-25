<?php

namespace App\Http\Controllers\Api;

use App\Exports\PayrollArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetAllocation;
use App\Models\AssetDisposal;
use App\Models\AssetRepair;
use App\Models\AssetTransfer;
use App\Models\DomainLabEquipment;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use App\Services\Assets\DomainLabEquipmentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class AssetController extends Controller
{
    public function __construct(
        private readonly AssetService $assets,
        private readonly AssetAccessService $access,
        private readonly DomainLabEquipmentService $domainLab,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->assets->dashboard($request->user(), $request->all())]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->assets->records($request->user(), $request->all())]);
    }

    public function allocationIndex(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->assets->allocations($request->user())]);
    }

    public function transferIndex(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->assets->transfers($request->user())]);
    }

    public function repairIndex(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->assets->repairs($request->user())]);
    }

    public function verificationIndex(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->assets->verifications($request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->all();
        $input['photo'] = $request->file('photo');
        $input['invoice'] = $request->file('invoice');

        return response()->json(['data' => $this->assets->register($request->user(), $input)], 201);
    }

    public function categories(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);
        app(\App\Services\Assets\AssetMasterService::class)->ensureSeeded();

        return response()->json(['data' => \App\Models\AssetCategory::query()->orderBy('sort_order')->get()]);
    }

    public function updateCategory(Request $request, \App\Models\AssetCategory $category): JsonResponse
    {
        return response()->json(['data' => $this->assets->updateCategory($request->user(), $category, $request->all())]);
    }

    public function locations(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->assets->locations($request->user(), $request->filled('center_id') ? $request->integer('center_id') : null)]);
    }

    public function storeLocation(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->assets->saveLocation($request->user(), $request->all())], 201);
    }

    public function expenseClaims(Request $request): JsonResponse
    {
        abort(404);
    }

    public function equipmentMasters(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->domainLab->masters($request->input('job_role'), $request->boolean('active_only'))]);
    }

    public function storeEquipmentMaster(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->domainLab->saveMaster($request->user(), $request->all())], 201);
    }

    public function updateEquipmentMaster(Request $request, DomainLabEquipment $equipment): JsonResponse
    {
        return response()->json(['data' => $this->domainLab->saveMaster($request->user(), $request->all(), $equipment)]);
    }

    public function importEquipmentMasters(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);

        return response()->json(['data' => $this->domainLab->importMasters($request->user(), $request->file('file'))]);
    }

    public function jobRoles(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->domainLab->jobRolesForCenter($request->user(), $request->integer('center_id'))]);
    }

    public function approvedEquipment(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->domainLab->approvedList(
            $request->user(),
            $request->integer('center_id'),
            (string) $request->input('job_role'),
            $request->input('qp_code'),
        )]);
    }

    public function domainLabIndex(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->domainLab->centreEquipment($request->user(), $request->all())]);
    }

    public function storeDomainLab(Request $request): JsonResponse
    {
        $input = $request->all();
        $input['photo'] = $request->file('photo');

        return response()->json(['data' => $this->domainLab->equipmentCard($this->domainLab->register($request->user(), $input, $this->assets))], 201);
    }

    public function updateDomainLab(Request $request, Asset $asset): JsonResponse
    {
        return response()->json(['data' => $this->domainLab->equipmentCard($this->domainLab->updateQuantities($request->user(), $asset, $request->all()))]);
    }

    public function show(Request $request, Asset $asset): JsonResponse
    {
        $this->access->assertCanViewAsset($request->user(), $asset);

        return response()->json(['data' => $this->assets->qr($request->user(), $asset)]);
    }

    public function scan(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->assets->findByToken($request->user(), (string) $request->input('token'))]);
    }

    public function allocate(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->assets->allocate($request->user(), $request->all())], 201);
    }

    public function returnAllocation(Request $request, AssetAllocation $allocation): JsonResponse
    {
        return response()->json(['data' => $this->assets->returnAllocation($request->user(), $allocation, $request->all())]);
    }

    public function transfer(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->assets->requestTransfer($request->user(), $request->all())], 201);
    }

    public function reviewTransfer(Request $request, AssetTransfer $transfer): JsonResponse
    {
        return response()->json(['data' => $this->assets->reviewTransfer($request->user(), $transfer, (string) $request->input('result'))]);
    }

    public function dispatchTransfer(Request $request, AssetTransfer $transfer): JsonResponse
    {
        return response()->json(['data' => $this->assets->dispatchTransfer($request->user(), $transfer)]);
    }

    public function receiveTransfer(Request $request, AssetTransfer $transfer): JsonResponse
    {
        return response()->json(['data' => $this->assets->receiveTransfer($request->user(), $transfer)]);
    }

    public function cancelTransfer(Request $request, AssetTransfer $transfer): JsonResponse
    {
        return response()->json(['data' => $this->assets->cancelTransfer($request->user(), $transfer, (string) $request->input('reason', 'Cancelled'))]);
    }

    public function repair(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->assets->reportRepair($request->user(), $request->all())], 201);
    }

    public function advanceRepair(Request $request, AssetRepair $repair): JsonResponse
    {
        return response()->json(['data' => $this->assets->advanceRepair($request->user(), $repair, (string) $request->input('status'), $request->input('final_condition'))]);
    }

    public function verify(Request $request): JsonResponse
    {
        $input = $request->all();
        $input['photo'] = $request->file('photo') ?: $request->file('evidence');

        return response()->json(['data' => $this->assets->verifyStock($request->user(), $input)], 201);
    }

    public function dispose(Request $request, Asset $asset): JsonResponse
    {
        return response()->json(['data' => $this->assets->requestDisposal($request->user(), $asset, (string) $request->input('reason'))], 201);
    }

    public function approveDisposal(Request $request, AssetDisposal $disposal): JsonResponse
    {
        return response()->json(['data' => $this->assets->approveDisposal($request->user(), $disposal)]);
    }

    public function category(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->assets->createCategory($request->user(), (string) $request->input('name'))], 201);
    }

    public function type(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->assets->createType(
            $request->user(),
            (int) $request->input('asset_category_id'),
            (string) $request->input('name'),
            (string) $request->input('tracking_mode', 'individual'),
        )], 201);
    }

    public function alerts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->assets->warrantyAlerts($request->user())]);
    }

    public function export(Request $request)
    {
        abort_unless($this->access->canViewModule($request->user()), 403);
        $report = (string) $request->query('report', 'register');
        $rows = $this->assets->reportRows($request->user(), $report);
        if ($request->query('format') === 'pdf') {
            return Pdf::loadView('assets.report', ['rows' => $rows, 'title' => 'Asset Report'])->setPaper('a4')->download('asset-register.pdf');
        }

        return Excel::download(new PayrollArrayExport($rows, 'Assets'), 'asset-register.xlsx');
    }
}
