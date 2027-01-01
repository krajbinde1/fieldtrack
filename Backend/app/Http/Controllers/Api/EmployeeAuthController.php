<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Exceptions\DeviceRegisteredException;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use App\Services\Auth\MobileSessionService;
use App\Services\Auth\MultipleAccountService;
use App\Services\ProfilePhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

class EmployeeAuthController extends Controller
{
    public function __construct(
        private readonly MobileSessionService $mobileSessions,
        private readonly ProfilePhotoService $photos,
        private readonly MultipleAccountService $multipleAccounts,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'login_id' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_id' => ['nullable', 'string', 'max:64'],
            'legacy_device_id' => ['nullable', 'string', 'max:64'],
            'stable_device_id' => ['nullable', 'string', 'max:64'],
        ]);

        $user = User::query()
            ->with([
                'employee.reportingManager',
                'employee.createdByUser',
                'employee.center.scheme',
                'employee.center.centerManagers',
            ])
            ->where('login_id', $credentials['login_id'])
            ->whereIn('role', UserRole::mobileValues())
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid login ID or password.',
            ], 422);
        }

        if (! $user->canLoginToMobile()) {
            return response()->json([
                'success' => false,
                'message' => 'This account is inactive.',
            ], 403);
        }

        try {
            $session = $this->mobileSessions->startSession(
                $user,
                $credentials['device_id'] ?? $request->header('X-Device-Id'),
                $credentials['legacy_device_id'] ?? $request->header('X-Legacy-Device-Id'),
                $credentials['stable_device_id'] ?? $request->header('X-Stable-Device-Id'),
            );
        } catch (DeviceRegisteredException) {
            return $this->mobileSessions->deviceRegisteredResponse();
        }

        $user->load(['employee.reportingManager']);

        return response()->json([
            'success' => true,
            'token' => $session['token'],
            'session_id' => $session['session_id'],
            'user' => $this->userData($user),
            'employee' => $user->employee ? $this->employeeData($user->employee) : null,
            'permissions' => $this->mobilePermissions($user),
            'multiple_accounts' => $this->multipleAccounts->status($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'employee.reportingManager',
            'employee.createdByUser',
            'employee.center.scheme',
            'employee.center.centerManagers',
        ]);

        if (! $user->canLoginToMobile()) {
            $request->user()->currentAccessToken()?->delete();

            return response()->json([
                'success' => false,
                'message' => 'This account is inactive.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'user' => $this->userData($user),
            'employee' => $user->employee ? $this->employeeData($user->employee) : null,
            'permissions' => $this->mobilePermissions($user),
            'multiple_accounts' => $this->multipleAccounts->status($user),
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => [
                'required',
                'confirmed',
                'different:current_password',
                Password::min(8)->mixedCase()->numbers()->symbols(),
            ],
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'The current password is incorrect.',
            ], 422);
        }

        $user->update([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.',
            'user' => $this->userData($user->fresh()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        $this->mobileSessions->endSession(
            $user,
            $token instanceof PersonalAccessToken ? $token : null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function publicUserData(User $user): array
    {
        return $this->userData($user);
    }

    /**
     * @return list<string>
     */
    public function publicMobilePermissions(User $user): array
    {
        return $this->mobilePermissions($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function publicEmployeeData(\App\Models\Employee $employee): array
    {
        return $this->employeeData($employee);
    }

    private function userData(User $user): array
    {
        return [
            'id' => $user->id,
            'employee_id' => $user->employee_id,
            'login_id' => $user->login_id,
            'name' => $user->name,
            'role' => $user->role,
            'role_label' => $user->roleEnum()->label(),
            'must_change_password' => $user->must_change_password,
            'profile_photo_url' => $this->photos->userPhotoUrl($user),
            'multiple_accounts' => $this->multipleAccounts->status($user),
        ];
    }

    /**
     * @return list<string>
     */
    private function mobilePermissions(User $user): array
    {
        $permissions = $user->roleEnum()->mobilePermissions();
        $user->loadMissing('employee');

        if ($user->isEmployeeUser() && $user->employee !== null) {
            $staffRole = $user->employee->staffRoleEnum();
            $permissions = array_merge($permissions, $staffRole->reservedPermissions());

            if (! $staffRole->canSubmitAdmissions()) {
                $permissions = array_values(array_filter(
                    $permissions,
                    static fn (string $permission): bool => ! in_array($permission, ['admissions', 'admission_targets'], true),
                ));
            }
        }

        return array_values(array_unique($permissions));
    }

    private function employeeData(Employee $employee): array
    {
        return [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'full_name' => $employee->full_name,
            'mobile' => $employee->mobile,
            'email' => $employee->email,
            'department' => $employee->department,
            'designation' => $employee->designation,
            'center_id' => $employee->center_id,
            'center_name' => $employee->center?->name,
            'scheme_id' => $employee->center?->scheme_id,
            'scheme_name' => $employee->center?->scheme?->name,
            'project_id' => $employee->center?->scheme_id,
            'project_name' => $employee->center?->scheme?->name,
            'reporting_manager' => $employee->reportingManager?->full_name,
            'base_location' => $employee->base_location,
            'joining_date' => $employee->joining_date?->toDateString(),
            'profile_photo_url' => $this->photos->employeeUrl($employee),
            'active' => (bool) $employee->status,
            'staff_role' => $employee->staffRoleEnum()->value,
            'staff_role_label' => $employee->staffRoleEnum()->label(),
            'center_manager_name' => $employee->createdByUser?->name
                ?? $employee->center?->centerManagers->pluck('name')->filter()->unique()->join(', '),
        ];
    }
}
