@php
    use App\Filament\Pages\AccountSettings;
    use App\Filament\Pages\ChangePassword;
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
    $photoUrl = $user instanceof \App\Models\User ? $user->getFilamentAvatarUrl() : null;
@endphp

@if ($user)
<div class="ft-sidebar-profile" data-ft-sidebar-profile>
    <details class="ft-sidebar-profile-menu">
        <summary class="ft-sidebar-profile-trigger" title="{{ $name }}" aria-label="Open account menu">
            <span class="ft-sidebar-profile-avatar" aria-hidden="true">
                @if (filled($photoUrl))
                    <img src="{{ $photoUrl }}" alt="">
                @else
                    {{ $initials }}
                @endif
            </span>
            <span class="ft-sidebar-profile-identity">
                <span class="ft-sidebar-profile-name">{{ $name }}</span>
                @if (filled($role))
                    <span class="ft-sidebar-profile-role">{{ $role }}</span>
                @endif
            </span>
        </summary>
        <div class="ft-sidebar-profile-panel" role="menu">
            @if (filled($profileUrl))
                <a class="ft-sidebar-profile-item" role="menuitem" href="{{ $profileUrl }}">Profile</a>
            @endif
            @if (filled($accountSettingsUrl))
                <a class="ft-sidebar-profile-item" role="menuitem" href="{{ $accountSettingsUrl }}">Account Settings</a>
            @endif
            <a class="ft-sidebar-profile-item" role="menuitem" href="{{ $changePasswordUrl }}">Change Password</a>
            <form method="POST" action="{{ $logoutUrl }}">
                @csrf
                <button type="submit" class="ft-sidebar-profile-item ft-sidebar-profile-logout" role="menuitem">Logout</button>
            </form>
        </div>
    </details>
</div>
@endif
