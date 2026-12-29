<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Notifications\DeviceRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    public function __construct(
        private readonly DeviceRegistrationService $registrations,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:255'],
            'platform' => ['nullable', 'string', 'max:32'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'installation_id' => ['required', 'string', 'max:64'],
        ]);

        $registration = $this->registrations->register($user, [
            'token' => $data['token'],
            'platform' => $data['platform'] ?? 'android',
            'device_name' => $data['device_name'] ?? null,
            'installation_id' => $data['installation_id'],
            'legacy_device_id' => $request->header('X-Legacy-Device-Id'),
            'stable_device_id' => $request->header('X-Stable-Device-Id') ?: $request->header('X-Device-Id'),
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $registration->id,
                'platform' => $registration->platform,
                'installation_id' => $registration->installation_id,
            ],
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'installation_id' => ['required', 'string', 'max:64'],
        ]);

        $this->registrations->unregister($user, $data['token'], $data['installation_id']);

        return response()->json(['success' => true]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
