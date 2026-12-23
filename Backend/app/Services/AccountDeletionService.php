<?php

namespace App\Services;

use App\Models\AccountDeletionRequest;
use App\Models\AccountDeletionRequestEvent;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Auth\MobileSessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountDeletionService
{
    public function __construct(private readonly MobileSessionService $sessions) {}

    public function submitFromApp(User $user, ?string $statement): AccountDeletionRequest
    {
        return DB::transaction(function () use ($user, $statement): AccountDeletionRequest {
            $open = $this->openRequestForUser($user);
            if ($open !== null) {
                $this->event($open, $user, 'duplicate_submission', 'Signed-in request repeated. The open request was kept.');

                return $open;
            }

            $request = AccountDeletionRequest::query()->create([
                'user_id' => $user->id,
                'login_id' => (string) $user->login_id,
                'channel' => 'app',
                'statement' => $statement,
                'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
                'identity_verified_at' => now(),
            ]);
            $this->event($request, $user, 'submitted', 'Submitted from the signed-in mobile application.');
            $this->event($request, $user, 'identity_verified', 'The signed-in session matched this login.');

            return $request;
        });
    }

    /**
     * Public web submission. The caller must show the same result whether or not an account matched.
     */
    public function submitFromWeb(string $loginId, string $contact, ?string $statement): void
    {
        $loginId = trim($loginId);
        $contact = trim($contact);
        $user = User::query()->with('employee')->where('login_id', $loginId)->first();

        DB::transaction(function () use ($user, $loginId, $contact, $statement): void {
            if ($user instanceof User && $this->contactMatches($user, $contact)) {
                $open = $this->openRequestForUser($user);
                if ($open !== null) {
                    $this->event($open, null, 'duplicate_submission', 'Web request repeated after identity already matched.');

                    return;
                }

                $request = AccountDeletionRequest::query()->create([
                    'user_id' => $user->id,
                    'login_id' => (string) $user->login_id,
                    'submitted_contact' => $contact,
                    'channel' => 'web',
                    'statement' => $statement,
                    'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
                    'identity_verified_at' => now(),
                ]);
                $this->event($request, null, 'submitted', 'Submitted from the public web form.');
                $this->event($request, null, 'identity_verified', 'Login ID matched the registered mobile number or email.');

                return;
            }

            $request = AccountDeletionRequest::query()->create([
                'user_id' => null,
                'login_id' => $loginId,
                'submitted_contact' => $contact,
                'channel' => 'web',
                'statement' => $statement,
                'status' => AccountDeletionRequest::STATUS_IDENTITY_UNVERIFIED,
            ]);
            $this->event($request, null, 'submitted', 'Submitted from the public web form.');
            $this->event($request, null, 'identity_unverified', 'The Login ID and contact did not match a registered mobile number or email.');
        });
    }

    public function reject(AccountDeletionRequest $request, User $admin, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }
        if (! in_array($request->status, [
            AccountDeletionRequest::STATUS_PENDING_REVIEW,
            AccountDeletionRequest::STATUS_IDENTITY_UNVERIFIED,
        ], true)) {
            throw ValidationException::withMessages(['status' => 'This request can no longer be rejected.']);
        }

        DB::transaction(function () use ($request, $admin, $reason): void {
            $request->forceFill([
                'status' => AccountDeletionRequest::STATUS_REJECTED,
                'decision_reason' => $reason,
                'decided_by' => $admin->id,
                'decided_at' => now(),
            ])->save();
            $this->event($request, $admin, 'rejected', $reason);
            $this->event($request, $admin, 'notice_not_emailed', 'The server does not send this decision by email. Deactivation was not treated as completed deletion.');
        });
    }

    public function approveDeactivation(AccountDeletionRequest $request, User $admin, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }
        if ($request->status !== AccountDeletionRequest::STATUS_PENDING_REVIEW || $request->user_id === null) {
            throw ValidationException::withMessages([
                'status' => 'Only an identity-matched request can deactivate a login.',
            ]);
        }

        DB::transaction(function () use ($request, $admin, $reason): void {
            /** @var User $user */
            $user = User::query()->whereKey($request->user_id)->lockForUpdate()->firstOrFail();

            $user->forceFill(['is_active' => false])->save();
            $this->sessions->resetDevice($user, $admin, 'account_deactivation');
            $user->tokens()->delete();
            DeviceToken::query()->where('user_id', $user->id)->delete();

            $request->forceFill([
                'status' => AccountDeletionRequest::STATUS_DEACTIVATED,
                'decision_reason' => $reason,
                'decided_by' => $admin->id,
                'decided_at' => now(),
                'deactivated_at' => now(),
            ])->save();

            $this->event($request, $admin, 'approved_deactivation', $reason);
            $this->event($request, $admin, 'sessions_revoked', 'Mobile and API tokens for this login were revoked.');
            $this->event($request, $admin, 'device_tokens_removed', 'Firebase device tokens for this login were removed.');
            $this->event($request, $admin, 'account_deactivated', 'The login was deactivated. Payroll, attendance, route, and financial records were not deleted.');
            $this->event($request, $admin, 'deletion_not_completed', 'Account deactivation is not completed account deletion.');
            $this->event($request, $admin, 'notice_not_emailed', 'The server does not email this decision. Use the support contact after the owner confirms that channel.');
        });
    }

    private function openRequestForUser(User $user): ?AccountDeletionRequest
    {
        return AccountDeletionRequest::query()
            ->where('user_id', $user->id)
            ->where('status', AccountDeletionRequest::STATUS_PENDING_REVIEW)
            ->latest()
            ->first();
    }

    private function contactMatches(User $user, string $contact): bool
    {
        $normalized = mb_strtolower(trim($contact));
        $emails = array_filter([
            mb_strtolower(trim((string) $user->email)),
            mb_strtolower(trim((string) $user->employee?->email)),
        ]);
        if ($normalized !== '' && in_array($normalized, $emails, true)) {
            return true;
        }

        $digits = preg_replace('/\D+/', '', $contact) ?? '';
        $mobile = preg_replace('/\D+/', '', (string) $user->employee?->mobile) ?? '';

        return $digits !== ''
            && $mobile !== ''
            && strlen($digits) === strlen($mobile)
            && hash_equals($mobile, $digits);
    }

    private function event(AccountDeletionRequest $request, ?User $actor, string $action, string $note): void
    {
        AccountDeletionRequestEvent::query()->create([
            'account_deletion_request_id' => $request->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'note' => $note,
        ]);
    }
}
