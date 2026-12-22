@php
use App\Filament\Pages\AccountSettings;
use App\Filament\Pages\ChangePassword;
use App\Filament\Pages\SelectCenter;
use App\Services\AdminCenterContext;
use Filament\Facades\Filament;

    $user = Filament::auth()->user() ?? auth()->user();
    $name = $user?->name ?? 'User';
    $role = $user && method_exists($user, 'roleEnum') ? ($user->roleEnum()->label() ?? '') : '';
    $words = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $first = $words[0] ?? 'U';
    $second = $words[1] ?? '';
    $initials = mb_strtoupper(
        mb_substr($first, 0, 1).(filled($second) ? mb_substr($second, 0, 1) : mb_substr($first, 1, 1))
    );
    $profileUrl = Filament::getProfileUrl();
    $accountSettingsUrl = AccountSettings::canAccess() ? AccountSettings::getUrl() : null;
    $changePasswordUrl = ChangePassword::getUrl();
    $logoutUrl = Filament::getLogoutUrl();
    $context = app(AdminCenterContext::class);
    $selectedCenter = $user ? $context->centerFor($user) : null;
    $showCenterSwitcher = $selectedCenter
        && $user instanceof \App\Models\User
        && $context->participatesInCenterSelection($user);
    $changeCenterUrl = $showCenterSwitcher && SelectCenter::canAccess() ? SelectCenter::getUrl() : null;
    $unreadNotifications = $user instanceof \App\Models\User
        ? \App\Models\AppNotification::query()->inboxVisible()->where('user_id', $user->id)->whereNull('read_at')->count()
        : 0;
    $notificationUrl = \App\Filament\Pages\NotificationInbox::canAccess()
        ? \App\Filament\Pages\NotificationInbox::getUrl()
        : null;
@endphp

@if ($user)
<div class="ft-topbar-user" data-ft-topbar-user>
    @if ($showCenterSwitcher)
        <div class="ft-change-center">
            <span class="ft-change-center-name">{{ $selectedCenter->name }}</span>
            <span class="ft-change-center-actions">
                @if (filled($changeCenterUrl))
                    <a class="ft-change-center-action" href="{{ $changeCenterUrl }}">Change Center</a>
                @endif
                <form class="ft-clear-center" method="POST" action="{{ route('admin.clear-center') }}">
                    @csrf
                    <button type="submit" class="ft-change-center-action">Back to All Centers</button>
                </form>
            </span>
        </div>
    @endif

    @if (filled($notificationUrl))
        <a class="ft-topbar-bell" href="{{ $notificationUrl }}" aria-label="Notifications" title="{{ $unreadNotifications > 0 ? $unreadNotifications.' unread notifications' : 'No new notifications' }}">
            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M10 2.4a5 5 0 0 0-5 5v1.7c0 .7-.2 1.3-.6 1.9L3.5 12.7A1.2 1.2 0 0 0 4.5 14.6h11a1.2 1.2 0 0 0 1-1.9l-.9-1.7a3.4 3.4 0 0 1-.6-1.9V7.4a5 5 0 0 0-5-5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
                <path d="M8 14.6a2 2 0 0 0 4 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
            </svg>
            @if ($unreadNotifications > 0)
                <span class="ft-topbar-bell-count">{{ $unreadNotifications > 9 ? '9+' : $unreadNotifications }}</span>
            @endif
        </a>
    @endif

    <details class="ft-topbar-profile">
        <summary class="ft-topbar-profile-trigger" aria-label="Open account menu">
            <span class="ft-topbar-avatar" aria-hidden="true">{{ $initials }}</span>
            <span class="ft-topbar-identity">
                <span class="ft-topbar-name">{{ $name }}</span>
                @if (filled($role))
                    <span class="ft-topbar-role">{{ $role }}</span>
                @endif
            </span>
        </summary>
        <div class="ft-topbar-menu" role="menu">
            @if (filled($profileUrl))
                <a class="ft-topbar-menu-item" role="menuitem" href="{{ $profileUrl }}">Profile</a>
            @endif
            @if (filled($accountSettingsUrl))
                <a class="ft-topbar-menu-item" role="menuitem" href="{{ $accountSettingsUrl }}">Account Settings</a>
            @endif
            <a class="ft-topbar-menu-item" role="menuitem" href="{{ $changePasswordUrl }}">Change Password</a>
            <form method="POST" action="{{ $logoutUrl }}">
                @csrf
                <button type="submit" class="ft-topbar-menu-item ft-topbar-menu-logout" role="menuitem">Logout</button>
            </form>
        </div>
    </details>
</div>

<script>
    (function () {
        if (window.__ftTopbarMenuGuard) {
            return;
        }
        window.__ftTopbarMenuGuard = true;
        document.addEventListener('click', function (event) {
            document.querySelectorAll('.ft-topbar-profile[open]').forEach(function (el) {
                if (!el.contains(event.target)) {
                    el.removeAttribute('open');
                }
            });
        });
    })();
</script>
@endif
