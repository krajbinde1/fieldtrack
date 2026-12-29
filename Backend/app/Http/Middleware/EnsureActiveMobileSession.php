<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Services\Auth\DeviceIdentity;
use App\Services\Auth\MobileSessionService;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures the authenticated Sanctum token is still the user's sole active mobile session.
 */
class EnsureActiveMobileSession
{
    public function __construct(
        private readonly MobileSessionService $sessions,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        if (! in_array($user->role, UserRole::mobileValues(), true)) {
            return response()->json([
                'success' => false,
                'message' => 'This account cannot access the mobile application.',
            ], 403);
        }

        $token = $user->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            return $next($request);
        }

        if ($token->name !== MobileSessionService::TOKEN_NAME) {
            return $next($request);
        }

        if (! $this->sessions->isActiveMobileToken($user, $token)) {
            return $this->sessions->sessionReplacedResponse();
        }

        $presented = [
            'device_id' => $request->header('X-Device-Id'),
            'legacy_device_id' => $request->header('X-Legacy-Device-Id'),
            'stable_device_id' => $request->header('X-Stable-Device-Id'),
        ];
        if ($user->deviceRegistrationRequired()
            && filled($presented['device_id'])
            && filled($user->active_mobile_device_id)
            && ! app(DeviceIdentity::class)->matches($user, $presented)
        ) {
            app(DeviceIdentity::class)->log($user, 'session_device_mismatch', $presented);

            return $this->sessions->sessionReplacedResponse();
        }

        return $next($request);
    }
}
