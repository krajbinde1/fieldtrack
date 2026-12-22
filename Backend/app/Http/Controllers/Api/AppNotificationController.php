<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Services\Notifications\ExpenseApprovalAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppNotificationController extends Controller
{
    public function __construct(
        private readonly ExpenseApprovalAlertService $expenseApprovalAlerts,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;

        $query = AppNotification::query()
            ->inboxVisible()
            ->where('user_id', $userId);

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $notifications = $query
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (AppNotification $notification): array => $this->present($notification));

        return response()->json([
            'success' => true,
            'unread_count' => $this->unreadCount($userId),
            'data' => $notifications,
        ]);
    }

    public function markRead(Request $request, AppNotification $notification): JsonResponse
    {
        $this->authorizeNotification($request, $notification);
        $notification->markRead();

        return response()->json([
            'success' => true,
            'unread_count' => $this->unreadCount((int) $request->user()->id),
            'data' => $this->present($notification->fresh() ?? $notification),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;

        AppNotification::query()
            ->inboxVisible()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'success' => true,
            'unread_count' => 0,
        ]);
    }

    public function expenseApprovalAlert(Request $request, AppNotification $notification): JsonResponse
    {
        $result = $this->expenseApprovalAlerts->resolve($request->user(), $notification);

        return response()->json([
            'success' => true,
            'eligible' => $result['eligible'],
            'data' => $result['data'],
        ]);
    }

    public function dismiss(Request $request, AppNotification $notification): JsonResponse
    {
        $this->authorizeNotification($request, $notification);
        $notification->dismiss();

        return response()->json([
            'success' => true,
            'unread_count' => $this->unreadCount((int) $request->user()->id),
        ]);
    }

    public function dismissAll(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;

        AppNotification::query()
            ->inboxVisible()
            ->where('user_id', $userId)
            ->update(['dismissed_at' => now()]);

        return response()->json([
            'success' => true,
            'unread_count' => 0,
        ]);
    }

    private function authorizeNotification(Request $request, AppNotification $notification): void
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 403);
        abort_if($notification->dismissed_at !== null, 404);
    }

    private function unreadCount(int $userId): int
    {
        return AppNotification::query()
            ->inboxVisible()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AppNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'title' => $notification->title,
            'body' => $notification->body,
            'data' => $notification->data ?? [],
            'read' => $notification->read_at !== null,
            'read_at' => $notification->read_at?->toDateTimeString(),
            'created_at' => $notification->created_at?->toDateTimeString(),
        ];
    }
}