<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use App\Services\ProfilePhotoPersister;
use App\Services\ProfilePhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfilePhotoController extends Controller
{
    public function __construct(
        private readonly ProfilePhotoPersister $persister,
        private readonly ProfilePhotoService $photos,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->owner($request);

        return $this->payload($user, 'Profile photo loaded.');
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'image', 'max:'.ProfilePhotoService::MAX_KILOBYTES, 'mimes:jpeg,jpg,png,webp'],
        ]);

        $file = $request->file('photo');
        $this->photos->assertValid($file);

        $user = $this->owner($request);
        $this->persister->applyUploadToUser($user, $file);

        return $this->payload($user->fresh(['employee.reportingManager', 'employee.createdByUser', 'employee.center.scheme', 'employee.center.centerManagers']), 'Profile photo updated.');
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->owner($request);
        $this->persister->removeFromUser($user);

        return $this->payload($user->fresh(['employee.reportingManager', 'employee.createdByUser', 'employee.center.scheme', 'employee.center.centerManagers']), 'Profile photo removed.');
    }

    private function owner(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->canLoginToMobile(), 403, 'This account is inactive.');

        return $user->load([
            'employee.reportingManager',
            'employee.createdByUser',
            'employee.center.scheme',
            'employee.center.centerManagers',
        ]);
    }

    private function payload(User $user, string $message): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'profile_photo_url' => $this->photos->userPhotoUrl($user),
            'user' => $this->userData($user),
            'employee' => $user->employee ? $this->employeeData($user->employee, $user) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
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
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function employeeData(Employee $employee, User $user): array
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
            'profile_photo_url' => $this->photos->userPhotoUrl($user),
            'active' => (bool) $employee->status,
            'staff_role' => $employee->staffRoleEnum()->value,
            'staff_role_label' => $employee->staffRoleEnum()->label(),
            'center_manager_name' => $employee->createdByUser?->name
                ?? $employee->center?->centerManagers->pluck('name')->filter()->unique()->join(', '),
        ];
    }
}
