<?php

namespace App\Http\Controllers\Api\Manager;

use App\Enums\CenterStaffRole;
use App\Http\Controllers\Controller;
use App\Models\Center;
use App\Models\Employee;
use App\Services\CenterStaffCredentialService;
use App\Services\DirectorWorkforceService;
use App\Services\OrganizationAccessService;
use App\Services\ProfilePhotoService;
use App\Support\LoginId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ManagerEmployeeController extends Controller
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly DirectorWorkforceService $workforce,
        private readonly CenterStaffCredentialService $credentials,
        private readonly ProfilePhotoService $photos,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->isAdminOrDirector() || $user->isCenterCoordinator()) {
            $payload = $this->workforce->index($request);

            return response()->json([
                'success' => true,
                'data' => $payload['data'],
                'meta' => $payload['meta'],
            ]);
        }
        $employees = $this->access->employeeQuery($user)
            ->with(['center:id,name', 'user:id,employee_id,login_id,profile_photo_path'])
            ->when($this->access->requestedCenterId($request), function ($query, int $centerId): void {
                $query->where('center_id', $centerId);
            })
            ->when($request->filled('search'), function ($query) use ($request): void {
                $term = '%'.$request->string('search').'%';
                $query->where(function ($inner) use ($term): void {
                    $inner->where('full_name', 'like', $term)
                        ->orWhere('employee_code', 'like', $term)
                        ->orWhere('mobile', 'like', $term);
                });
            })
            ->orderBy('full_name')
            ->limit(200)
            ->get()
            ->map(fn (Employee $employee) => $this->employeePayload($employee))
            ->values();

        $centers = $this->access->centerQuery($user)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Center $center) => [
                'id' => $center->id,
                'name' => $center->name,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => $employees,
            'meta' => [
                'centers' => $centers,
                'staff_roles' => CenterStaffRole::options(),
                'can_create' => $this->access->canManageEmployees($user),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($this->access->canManageEmployees($actor), 403);

        $centerIds = $this->access->visibleCenterIds($actor) ?? [];
        $data = $request->validate([
            'center_id' => ['nullable', 'integer', Rule::in($centerIds === [] ? [0] : $centerIds)],
            'full_name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'regex:/^[6-9][0-9]{9}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'staff_role' => ['required', Rule::in(array_keys(CenterStaffRole::assignableOptions()))],
            'status' => ['sometimes', 'boolean'],
            'travel_km_rate' => ['nullable', 'numeric', 'min:0.01', 'max:9999', Rule::requiredIf(fn () => $request->input('staff_role') === 'mobilizer')],
            'monthly_km_limit' => ['nullable', 'numeric', 'min:0.01', 'max:99999', Rule::requiredIf(fn () => $request->input('staff_role') === 'mobilizer')],
        ]);

        if (count($centerIds) === 1) {
            $data['center_id'] = $centerIds[0];
        }

        $center = Center::query()->find($data['center_id'] ?? null);
        abort_unless(
            $center !== null && $this->access->canManageEmployees($actor, $center),
            403,
            'You can only create users for your own Center.',
        );

        $role = CenterStaffRole::tryFromMixed($data['staff_role'] ?? null);

        $employee = DB::transaction(function () use ($actor, $center, $data, $role): Employee {
            return $this->credentials->placeEmployee([
                'center_id' => $center->id,
                'full_name' => $data['full_name'],
                'mobile' => $data['mobile'],
                'email' => $data['email'] ?? null,
                'staff_role' => $role->value,
                'designation' => $role->label(),
                'department' => 'Center',
                'created_by_user_id' => $actor->id,
                'status' => (bool) ($data['status'] ?? true),
                'travel_km_rate' => $data['travel_km_rate'] ?? null,
                'monthly_km_limit' => $data['monthly_km_limit'] ?? null,
            ])->load(['center:id,name', 'user:id,employee_id,login_id']);
        });

        return response()->json([
            'success' => true,
            'data' => $this->employeePayload($employee),
        ], $this->credentials->reusedExistingAccount ? 200 : 201);
    }

    public function resetPassword(Request $request, Employee $employee): JsonResponse
    {
        $actor = $request->user();
        abort_unless(
            $employee->center !== null
                && $this->access->canManageEmployees($actor, $employee->center)
                && $this->access->canViewEmployee($actor, $employee),
            403,
            'You can only reset passwords for users in your own Center.',
        );

        $password = $this->credentials->resetPassword($employee->load('user'));

        return response()->json([
            'success' => true,
            'message' => LoginId::defaultPasswordResetMessage($password),
            'data' => [
                'id' => $employee->id,
                'login_id' => $employee->user?->login_id,
                'default_password' => $password,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function employeePayload(Employee $employee): array
    {
        return [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'full_name' => $employee->full_name,
            'mobile' => $employee->mobile,
            'email' => $employee->email,
            'designation' => $employee->designation,
            'staff_role' => $employee->staffRoleEnum()->value,
            'staff_role_label' => $employee->staffRoleEnum()->label(),
            'center_id' => $employee->center_id,
            'center_name' => $employee->center?->name,
            'login_id' => $employee->user?->login_id,
            'status' => (bool) $employee->status,
            'travel_km_rate' => $employee->travel_km_rate,
            'monthly_km_limit' => $employee->monthly_km_limit,
            'profile_photo_url' => $this->photos->employeeUrl($employee),
        ];
    }
}
