<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\MultipleAccountService;
use App\Services\ProfilePhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MultipleAccountController extends Controller
{
    public function __construct(
        private readonly MultipleAccountService $accounts,
        private readonly ProfilePhotoService $photos,
        private readonly EmployeeAuthController $auth,
    ) {}

    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $status = $this->accounts->status($user);

        return response()->json([
            'success' => true,
            'data' => [
                ...$status,
                'accounts' => $this->accountsPayload($status),
            ],
        ]);
    }

    public function add(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'login_id' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_id' => ['nullable', 'string', 'max:64'],
            'legacy_device_id' => ['nullable', 'string', 'max:64'],
            'stable_device_id' => ['nullable', 'string', 'max:64'],
        ]);

        $added = $this->accounts->addFinanceAccount(
            $request->user(),
            $credentials['login_id'],
            $credentials['password'],
            [
                'device_id' => $credentials['device_id'] ?? $request->header('X-Device-Id'),
                'legacy_device_id' => $credentials['legacy_device_id'] ?? $request->header('X-Legacy-Device-Id'),
                'stable_device_id' => $credentials['stable_device_id'] ?? $request->header('X-Stable-Device-Id'),
            ],
        );

        $finance = $added['user']->load([
            'employee.reportingManager',
            'employee.createdByUser',
            'employee.center.scheme',
            'employee.center.centerManagers',
        ]);

        return response()->json([
            'success' => true,
            'token' => $added['token'],
            'session_id' => $added['session_id'],
            'user' => $this->auth->publicUserData($finance),
            'employee' => $finance->employee ? $this->auth->publicEmployeeData($finance->employee) : null,
            'permissions' => $this->auth->publicMobilePermissions($finance),
        ]);
    }

    public function switchAccount(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
        ]);
        $this->accounts->recordSwitch($request->user(), (int) $data['user_id']);

        return $this->status($request);
    }

    public function remove(Request $request): JsonResponse
    {
        $this->accounts->removeAdditional($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Additional account removed.',
        ]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $this->accounts->logoutAll($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Logged out of all accounts.',
        ]);
    }

    /**
     * @param  array{enabled: bool, can_add: bool, director_user_id: ?int, finance_user_id: ?int}  $status
     * @return list<array<string, mixed>>
     */
    private function accountsPayload(array $status): array
    {
        $accounts = [];
        foreach (['director_user_id', 'finance_user_id'] as $key) {
            $id = $status[$key] ?? null;
            if (! is_int($id) || $id < 1) {
                continue;
            }
            $user = User::query()->with('employee')->find($id);
            if (! $user instanceof User) {
                continue;
            }
            $accounts[] = [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role,
                'role_label' => $user->roleEnum()->label(),
                'profile_photo_url' => $this->photos->userPhotoUrl($user),
                'is_primary' => $user->isDirector(),
            ];
        }

        return $accounts;
    }
}
