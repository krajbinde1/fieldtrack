<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Models\AppNotification;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class NotificationInbox extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'notifications';

    protected static ?string $title = 'Notifications';

    protected string $view = 'filament.pages.notification-inbox';

    public string $filter = 'all';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->isAdmin() || $user->isDirector() || $user->isCenterCoordinator() || $user->isCenterManager() || $user->isFinanceTeam());
    }

  protected function getHeaderActions(): array
  {
    return [
      Action::make('markAllRead')
        ->label('Mark all as read')
        ->action(fn () => $this->markAllRead()),
      Action::make('clearAll')
        ->label('Clear all')
        ->color('danger')
        ->requiresConfirmation()
        ->modalHeading('Clear all notifications?')
        ->modalDescription('This only removes notifications from your inbox. Expenses, tasks, and approvals are not deleted.')
        ->action(fn () => $this->dismissAll()),
    ];
  }

    public function setFilter(string $filter): void
    {
        if (! in_array($filter, ['all', 'unread'], true)) {
            return;
        }
        $this->filter = $filter;
    }

    /**
     * @return list<AppNotification>
     */
    public function items(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $query = AppNotification::query()
            ->inboxVisible()
            ->where('user_id', $user->id);

        if ($this->filter === 'unread') {
            $query->whereNull('read_at');
        }

        return $query
            ->latest('id')
            ->limit(100)
            ->get()
            ->all();
    }

    public function markAllRead(): void
    {
        $user = $this->requireUser();

        AppNotification::query()
            ->inboxVisible()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function dismissAll(): void
    {
        $user = $this->requireUser();

        AppNotification::query()
            ->inboxVisible()
            ->where('user_id', $user->id)
            ->update(['dismissed_at' => now()]);
    }

    public function markRead(int $id): void
    {
        $notification = $this->findOwned($id);
        $notification->markRead();
    }

    public function dismiss(int $id): void
    {
        $notification = $this->findOwned($id);
        $notification->dismiss();
    }

    public function openNotification(int $id): void
    {
        $notification = $this->findOwned($id);
        $notification->markRead();

        $claimId = $notification->data['expense_claim_id'] ?? null;
        if (filled($claimId)) {
            $this->redirect(ExpenseClaimResource::getUrl('view', ['record' => $claimId]));

            return;
        }

        $webRoute = $notification->data['web_route'] ?? null;
        if (is_string($webRoute) && str_starts_with($webRoute, '/')) {
            $this->redirect($webRoute);
        }
    }

    private function requireUser(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function findOwned(int $id): AppNotification
    {
        $user = $this->requireUser();

        return AppNotification::query()
            ->inboxVisible()
            ->where('user_id', $user->id)
            ->whereKey($id)
            ->firstOrFail();
    }
}