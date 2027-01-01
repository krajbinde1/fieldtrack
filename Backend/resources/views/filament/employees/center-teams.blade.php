@php
    $directory = $directory ?? ['centers' => [], 'centerOptions' => [], 'hasCenters' => false];
@endphp

<div class="ft-centers">
    <div class="ft-centers-toolbar">
        <label class="ft-centers-search">
            <span class="ft-sr">Search centers or team members</span>
            <input
                type="search"
                wire:model.live.debounce.300ms="teamSearch"
                placeholder="Search center, name, mobile, or role"
                autocomplete="off"
            />
        </label>
        <label class="ft-centers-field">
            <span>Center</span>
            <select wire:model.live="teamCenterId">
                <option value="">All centers</option>
                @foreach ($directory['centerOptions'] as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="ft-centers-field">
            <span>Role</span>
            <select wire:model.live="teamRole">
                <option value="">All roles</option>
                @foreach ($this->teamRoleOptions() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="ft-centers-field">
            <span>Status</span>
            <select wire:model.live="teamStatus">
                <option value="">All statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </label>
        <div class="ft-centers-bulk">
            <button type="button" wire:click="expandAllTeams">Expand All</button>
            <button type="button" wire:click="collapseAllTeams">Collapse All</button>
        </div>
    </div>

    @if ($this->blockedDeleteNotice !== '')
        <div class="ft-centers-blocked" role="alert">
            <p>{{ $this->blockedDeleteNotice }}</p>
            <div class="ft-centers-blocked-actions">
                <button type="button" wire:click="deactivateBlockedMember">Deactivate instead</button>
                <button type="button" wire:click="dismissBlockedDeletion">Dismiss</button>
            </div>
        </div>
    @endif

    @forelse ($directory['centers'] as $center)
        <section class="ft-centers-card" wire:key="center-team-{{ $center['id'] }}">
            <button
                type="button"
                class="ft-centers-head"
                wire:click="setTeamCenterOpen({{ $center['id'] }}, {{ $center['open'] ? 'false' : 'true' }})"
                aria-expanded="{{ $center['open'] ? 'true' : 'false' }}"
            >
                <span class="ft-centers-chevron @if ($center['open']) is-open @endif" aria-hidden="true">
                    <svg viewBox="0 0 20 20" fill="currentColor"><path d="M7.2 4.5a1 1 0 0 1 1.4 0l5 5.2a1 1 0 0 1 0 1.4l-5 5.2a1 1 0 1 1-1.4-1.4L11.4 10 7.2 5.9a1 1 0 0 1 0-1.4Z"/></svg>
                </span>
                <span class="ft-centers-identity">
                    <span class="ft-centers-name">{{ $center['name'] }}</span>
                    <span class="ft-centers-project">{{ $center['project'] }}</span>
                </span>
                <span class="ft-centers-manager">
                    <span class="ft-centers-kicker">Center Manager</span>
                    <span @class(['is-empty' => ! $center['hasManager']])>{{ $center['managerName'] }}</span>
                </span>
                <span class="ft-centers-stats">
                    <span><strong>{{ $center['total'] }}</strong> Team</span>
                    <span class="is-active"><strong>{{ $center['active'] }}</strong> Active</span>
                    <span class="is-inactive"><strong>{{ $center['inactive'] }}</strong> Inactive</span>
                </span>
            </button>

            @if ($center['open'])
                <div class="ft-centers-body">
                    @if ($center['canAdd'] && $center['addUrl'])
                        <div class="ft-centers-add">
                            <a href="{{ $center['addUrl'] }}">Add Team Member</a>
                        </div>
                    @endif

                    <div class="ft-centers-manager-panel">
                        <h3>Center Manager</h3>
                        @if (($center['managers'] ?? []) !== [])
                            @include('filament.employees.center-team-table', [
                                'people' => $center['managers'],
                                'centerId' => $center['id'],
                            ])
                        @elseif ($center['hasManager'])
                            <p class="ft-centers-empty">The Center Manager does not match the current filter.</p>
                        @else
                            <p class="ft-centers-empty">No Center Manager is assigned to this center.</p>
                        @endif
                    </div>

                    <div class="ft-centers-staff">
                        <h3>Project Managers</h3>
                        @if (($center['projectManagers'] ?? []) === [])
                            <p class="ft-centers-empty">No Project Manager is assigned to this center.</p>
                        @else
                            @include('filament.employees.center-team-table', [
                                'people' => $center['projectManagers'],
                                'centerId' => $center['id'],
                            ])
                        @endif
                    </div>

                    <div class="ft-centers-staff">
                        <h3>Team Members</h3>
                        @if ($center['employees'] === [])
                            <p class="ft-centers-empty">No other team members are assigned to this center.</p>
                        @else
                            @include('filament.employees.center-team-table', [
                                'people' => $center['employees'],
                                'centerId' => $center['id'],
                            ])
                        @endif
                    </div>
                </div>
            @endif
        </section>
    @empty
        <p class="ft-centers-none">
            {{ $directory['hasCenters'] ? 'No centers match your search.' : 'No centers are assigned.' }}
        </p>
    @endforelse

    @if ($this->photoId > 0)
        <div class="ft-centers-photo-modal" role="dialog" aria-modal="true" aria-labelledby="ft-photo-title">
            <div class="ft-centers-photo-card">
                <h3 id="ft-photo-title">Update Photo</h3>
                <p>JPG, JPEG or PNG, up to 5 MB. The photo is cropped to a square avatar.</p>
                <input type="file" wire:model="teamPhoto" accept="image/jpeg,image/png">
                @error('teamPhoto') <p class="ft-centers-photo-error">{{ $message }}</p> @enderror
                <div class="ft-centers-photo-actions">
                    <button type="button" wire:click="saveTeamPhoto">Save Photo</button>
                    <button type="button" wire:click="removeTeamPhoto">Remove Photo</button>
                    <button type="button" wire:click="cancelPhotoUpdate">Cancel</button>
                </div>
            </div>
        </div>
    @endif
</div>

<style>
    .ft-centers { display: flex; flex-direction: column; gap: 0.75rem; }
    .ft-centers-toolbar { display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: end; padding: 0.8rem; border: 1px solid rgba(15, 23, 42, 0.08); border-radius: 14px; background: #fff; }
    .ft-centers-search { flex: 1 1 16rem; }
    .ft-centers-search input, .ft-centers-field select {
        width: 100%; height: 2.4rem; border: 1px solid rgba(15, 23, 42, 0.12); border-radius: 10px;
        background: #fff; color: #0f172a; padding: 0 0.7rem; font-size: 0.86rem;
    }
    .ft-centers-search input:focus, .ft-centers-field select:focus { outline: 2px solid rgba(109, 94, 246, 0.35); border-color: #6d5ef6; }
    .ft-centers-field { display: flex; flex-direction: column; gap: 0.2rem; flex: 0 1 11rem; font-size: 0.72rem; font-weight: 700; color: #64748b; }
    .ft-centers-bulk { display: flex; gap: 0.4rem; margin-left: auto; }
    .ft-centers-bulk button, .ft-centers-add a {
        border: 1px solid rgba(109, 94, 246, 0.28); border-radius: 999px; background: rgba(109, 94, 246, 0.08);
        color: #3b1d6d; font-size: 0.78rem; font-weight: 800; padding: 0.45rem 0.8rem; cursor: pointer; text-decoration: none;
    }
    .ft-centers-bulk button:hover, .ft-centers-add a:hover { background: rgba(109, 94, 246, 0.16); }
    .ft-centers-card { border: 1px solid rgba(15, 23, 42, 0.08); border-radius: 14px; background: #fff; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05), 0 8px 24px rgba(15, 23, 42, 0.04); overflow: hidden; }
    .ft-centers-head { display: grid; grid-template-columns: auto minmax(0, 1.4fr) minmax(8rem, 1fr) auto; gap: 0.8rem; align-items: center; width: 100%; padding: 0.9rem 1rem; border: 0; background: #fff; text-align: left; cursor: pointer; }
    .ft-centers-head:hover { background: #f8f7ff; }
    .ft-centers-chevron { display: inline-flex; color: #5b3aa8; transition: transform 0.15s ease; }
    .ft-centers-chevron svg { width: 1.1rem; height: 1.1rem; }
    .ft-centers-chevron.is-open { transform: rotate(90deg); }
    .ft-centers-identity, .ft-centers-manager { display: flex; flex-direction: column; min-width: 0; }
    .ft-centers-name { font-size: 0.95rem; font-weight: 800; color: #0f172a; }
    .ft-centers-project, .ft-centers-kicker { font-size: 0.72rem; font-weight: 700; color: #64748b; }
    .ft-centers-manager span:last-child { font-size: 0.86rem; font-weight: 700; color: #1e1b4b; }
    .ft-centers-manager .is-empty { color: #94a3b8; font-weight: 600; }
    .ft-centers-stats { display: flex; flex-wrap: wrap; gap: 0.35rem; justify-content: flex-end; }
    .ft-centers-stats span { border-radius: 999px; background: #f1f5f9; color: #334155; font-size: 0.72rem; font-weight: 700; padding: 0.28rem 0.55rem; }
    .ft-centers-stats .is-active { background: #dcfce7; color: #166534; }
    .ft-centers-stats .is-inactive { background: #f1f5f9; color: #64748b; }
    .ft-centers-body { padding: 0 1rem 1rem; border-top: 1px solid #eef2ff; }
    .ft-centers-add { display: flex; justify-content: flex-end; padding-top: 0.8rem; }
    .ft-centers-manager-panel { margin-top: 0.8rem; padding: 0.75rem; border: 1px solid rgba(109, 94, 246, 0.28); border-radius: 12px; background: rgba(109, 94, 246, 0.08); }
    .ft-centers-staff { margin-top: 0.9rem; }
    .ft-centers-manager-panel h3, .ft-centers-staff h3 { margin: 0 0 0.45rem; font-size: 0.75rem; font-weight: 800; letter-spacing: 0.03em; text-transform: uppercase; color: #5b3aa8; }
    .ft-centers-empty, .ft-centers-none { margin: 0.2rem 0 0; color: #64748b; font-size: 0.84rem; }
    .ft-centers-table-wrap { overflow-x: auto; }
    .ft-centers-table { width: 100%; border-collapse: collapse; min-width: 46rem; }
    .ft-centers-table th { text-align: left; font-size: 0.68rem; letter-spacing: 0.03em; text-transform: uppercase; color: #64748b; padding: 0.35rem 0.45rem; border-bottom: 1px solid rgba(91, 58, 168, 0.15); }
    .ft-centers-table td { padding: 0.55rem 0.45rem; border-bottom: 1px solid rgba(15, 23, 42, 0.06); font-size: 0.82rem; color: #0f172a; vertical-align: middle; }
    .ft-centers-table tr:last-child td { border-bottom: 0; }
    .ft-centers-person { display: inline-flex; align-items: center; gap: 0.5rem; font-weight: 700; }
    .ft-centers-avatar { width: 2rem; height: 2rem; border-radius: 999px; object-fit: cover; background: #15336B; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 0.68rem; font-weight: 800; }
    .ft-centers-photo-modal { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); display: flex; align-items: center; justify-content: center; z-index: 40; }
    .ft-centers-photo-card { width: min(24rem, calc(100% - 2rem)); background: #fff; border-radius: 14px; padding: 1rem; display: flex; flex-direction: column; gap: 0.6rem; }
    .ft-centers-photo-card h3 { margin: 0; font-size: 1rem; }
    .ft-centers-photo-card p { margin: 0; color: #64748b; font-size: 0.82rem; }
    .ft-centers-photo-error { color: #b91c1c !important; }
    .ft-centers-photo-actions { display: flex; flex-wrap: wrap; gap: 0.4rem; }
    .ft-centers-photo-actions button { border: 0; border-radius: 8px; background: #0B2D6B; color: #fff; font-size: 0.78rem; font-weight: 800; padding: 0.4rem 0.7rem; cursor: pointer; }
    .ft-centers-actions .is-photo { color: #0B2D6B; display: inline-flex; align-items: center; }
    .ft-centers-badge { display: inline-flex; border-radius: 999px; padding: 0.12rem 0.45rem; font-size: 0.72rem; font-weight: 800; }
    .ft-centers-badge.is-active { background: #dcfce7; color: #166534; }
    .ft-centers-badge.is-inactive { background: #e2e8f0; color: #475569; }
    .ft-centers-actions { display: flex; flex-wrap: wrap; gap: 0.3rem; }
    .ft-centers-blocked { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 0.75rem; padding: 0.8rem 0.9rem; border: 1px solid rgba(220, 38, 38, 0.28); border-radius: 12px; background: #fef2f2; }
    .ft-centers-blocked p { margin: 0; white-space: pre-line; color: #7f1d1d; font-size: 0.84rem; font-weight: 700; }
    .ft-centers-blocked-actions { display: flex; gap: 0.4rem; }
    .ft-centers-blocked-actions button { border: 0; border-radius: 999px; background: #fff; color: #7f1d1d; font-size: 0.75rem; font-weight: 800; padding: 0.4rem 0.7rem; cursor: pointer; }
    .ft-centers-actions a, .ft-centers-actions button {
        border: 0; border-radius: 8px; background: #fff; font-size: 0.75rem; font-weight: 800;
        padding: 0.28rem 0.45rem; cursor: pointer; text-decoration: none;
    }
    .ft-centers-actions a, .ft-centers-actions .is-edit { color: #5b21b6; }
    .ft-centers-actions .is-reset { color: #b45309; }
    .ft-centers-actions .is-device-on { background: #DCEFE7; color: #276D59; }
    .ft-centers-actions .is-device-off { background: #E8EDF0; color: #566773; }
    .ft-centers-manager-panel .ft-centers-actions a, .ft-centers-manager-panel .ft-centers-actions button { background: rgba(255, 255, 255, 0.8); }
    .ft-centers-actions a:hover, .ft-centers-actions button:hover { background: #eef2ff; }
    .ft-centers-actions .is-danger { color: #dc2626; }
    .ft-sr { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); border: 0; }
    @media (max-width: 900px) {
        .ft-centers-head { grid-template-columns: auto 1fr; }
        .ft-centers-manager, .ft-centers-stats { grid-column: 2; }
        .ft-centers-stats { justify-content: flex-start; }
    }
    @media (max-width: 720px) {
        .ft-centers-bulk { width: 100%; margin-left: 0; }
        .ft-centers-table { min-width: 0; }
        .ft-centers-table thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); }
        .ft-centers-table tr { display: block; margin-bottom: 0.55rem; border: 1px solid rgba(15, 23, 42, 0.08); border-radius: 10px; background: #fff; }
        .ft-centers-table td { display: flex; justify-content: space-between; gap: 0.75rem; align-items: center; border-bottom: 1px solid #f1f5f9; }
        .ft-centers-table td::before { content: attr(data-label); color: #64748b; font-size: 0.68rem; font-weight: 800; text-transform: uppercase; }
        .ft-centers-actions { justify-content: flex-end; }
    }
</style>
