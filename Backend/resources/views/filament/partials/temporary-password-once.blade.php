@if (! empty($this->passwordManagementUserId))
    <div class="sn-temp-password" role="dialog" aria-modal="true">
        <div class="sn-temp-password-card">
            <h2>Password Management</h2>
            <p>The current password cannot be retrieved. Passwords are stored as a secure hash.</p>
            @if ($this->passwordManagementError !== '')
                <p style="color:#b91c1c;">{{ $this->passwordManagementError }}</p>
            @endif
            <label>Confirm your administrator password
                <input type="password" wire:model="passwordManagementAdminPassword" autocomplete="current-password">
            </label>
            <label style="display:flex;gap:0.4rem;align-items:flex-start;margin-top:0.6rem;">
                <input type="checkbox" wire:model="passwordManagementConfirmed">
                <span>I confirm this password reset. The user must change the temporary password on the next login.</span>
            </label>
            <div class="sn-temp-password-row" style="margin-top:0.8rem;">
                <button type="button" wire:click="submitPasswordManagement">Reset Password</button>
                <button type="button" wire:click="cancelPasswordManagement">Cancel</button>
            </div>
        </div>
    </div>
@endif
@if (filled($this->temporaryPasswordOnce ?? null))
    <div class="sn-temp-password" role="dialog" aria-modal="true" aria-labelledby="sn-temp-password-title">
        <div class="sn-temp-password-card">
            <h2 id="sn-temp-password-title">Temporary password</h2>
            <p>This password is shown only once. Copy it now. It is not stored in plaintext.</p>
            <div class="sn-temp-password-row">
                <code>{{ $this->temporaryPasswordVisible ? $this->temporaryPasswordOnce : str_repeat('•', strlen((string) $this->temporaryPasswordOnce)) }}</code>
                <button type="button" wire:click="toggleTemporaryPasswordVisibility">{{ $this->temporaryPasswordVisible ? 'Hide' : 'Show' }}</button>
                <button type="button" x-data x-on:click="navigator.clipboard.writeText(@js($this->temporaryPasswordOnce))">Copy</button>
            </div>
            <button type="button" class="sn-temp-password-close" wire:click="dismissTemporaryPassword">Done</button>
        </div>
    </div>
    <style>
        .sn-temp-password { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex; align-items: center; justify-content: center; z-index: 80; padding: 1rem; }
        .sn-temp-password-card { width: min(28rem, 100%); background: #fff; border-radius: 16px; padding: 1.1rem 1.2rem; color: #18374D; box-shadow: 0 18px 40px rgba(15, 23, 42, 0.18); }
        .sn-temp-password-card h2 { margin: 0 0 0.4rem; font-size: 1.05rem; }
        .sn-temp-password-card p { margin: 0 0 0.8rem; color: #64748B; font-size: 0.88rem; }
        .sn-temp-password-row { display: flex; flex-wrap: wrap; gap: 0.4rem; align-items: center; }
        .sn-temp-password-row code { flex: 1; min-width: 10rem; background: #F7F8F5; border-radius: 10px; padding: 0.55rem 0.7rem; font-size: 0.92rem; }
        .sn-temp-password-row button, .sn-temp-password-close { border: 0; border-radius: 8px; padding: 0.4rem 0.7rem; font-weight: 700; cursor: pointer; }
        .sn-temp-password-row button { background: #E8EEF2; color: #18374D; }
        .sn-temp-password-close { margin-top: 0.9rem; background: #287D80; color: #fff; }
    </style>
@endif
