<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Services\Vendors\VendorLedgerService;
use App\Services\Vendors\VendorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VendorController extends Controller
{
    use RespondsWithJson;

    public function __construct(
        private readonly VendorService $vendors,
        private readonly VendorLedgerService $ledger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'center_id' => ['nullable', 'integer', 'exists:centers,id'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $rows = $this->vendors
            ->queryFor(
                $request->user(),
                isset($data['center_id']) ? (int) $data['center_id'] : null,
                $data['search'] ?? null,
            )
            ->limit(50)
            ->get(['id', 'name', 'contact_person', 'mobile', 'gstin']);

        return $this->ok('Vendors loaded.', ['vendors' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:2000'],
            'gstin' => ['nullable', 'string', 'max:20'],
            'pan' => ['nullable', 'string', 'max:12'],
            'bank_account_holder' => ['nullable', 'string', 'max:190'],
            'bank_name' => ['nullable', 'string', 'max:190'],
            'bank_account_number' => ['nullable', 'string', 'max:40'],
            'bank_ifsc' => ['nullable', 'string', 'max:16'],
            'center_id' => ['nullable', 'integer', 'exists:centers,id'],
        ]);

        $vendor = $this->vendors->create(
            $request->user(),
            $payload,
            isset($payload['center_id']) ? (int) $payload['center_id'] : null,
        );

        return $this->ok('Vendor created.', [
            'vendor' => [
                'id' => $vendor->id,
                'name' => $vendor->name,
                'mobile' => $vendor->mobile,
            ],
        ], 201);
    }

    public function show(Request $request, Vendor $vendor): JsonResponse
    {
        $centerId = $request->integer('center_id') ?: null;
        $summary = $this->ledger->summaryForVendor($request->user(), $vendor, $centerId);

        return $this->ok('Vendor ledger loaded.', [
            'vendor' => $vendor->only(['id', 'name', 'contact_person', 'mobile', 'gstin', 'is_active']),
            'summary' => $summary,
            'payments' => $this->ledger->paymentHistory($request->user(), $vendor, $centerId),
        ]);
    }

    public function outstanding(Request $request): JsonResponse
    {
        $data = $request->validate([
            'center_id' => ['nullable', 'integer', 'exists:centers,id'],
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'],
        ]);

        $rows = $this->ledger->outstandingRows(
            $request->user(),
            isset($data['center_id']) ? (int) $data['center_id'] : null,
            isset($data['vendor_id']) ? (int) $data['vendor_id'] : null,
        );

        return $this->ok('Vendor outstanding loaded.', ['outstanding' => $rows]);
    }
}