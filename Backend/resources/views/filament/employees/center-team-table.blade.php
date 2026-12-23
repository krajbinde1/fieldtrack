<div class="ft-centers-table-wrap">
    <table class="ft-centers-table">
        <thead>
            <tr>
                <th scope="col">Employee Name</th>
                <th scope="col">Mobile Number</th>
                <th scope="col">Email</th>
                <th scope="col">Login ID</th>
                <th scope="col">Login Role</th>
                <th scope="col">Active Status</th>
                <th scope="col">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($people as $person)
                <tr wire:key="team-{{ $centerId }}-{{ $person['kind'] }}-{{ $person['id'] }}">
                    <td data-label="Employee Name">
                        <span class="ft-centers-person">
                            @if (! empty($person['photoUrl']))
                                <img class="ft-centers-avatar" src="{{ $person['photoUrl'] }}" alt="">
                            @else
                                <span class="ft-centers-avatar is-initials">{{ $person['initials'] ?? 'U' }}</span>
                            @endif
                            <span>{{ $person['name'] }}</span>
                        </span>
                    </td>
                    <td data-label="Mobile Number">{{ $person['mobile'] }}</td>
                    <td data-label="Email">{{ $person['email'] }}</td>
                    <td data-label="Login ID">{{ $person['login_id'] }}</td>
                    <td data-label="Login Role">{{ $person['role'] }}</td>
                    <td data-label="Active Status">
                        <span class="ft-centers-badge {{ $person['active'] ? 'is-active' : 'is-inactive' }}">
                            {{ $person['active'] ? 'Active' : 'Inactive' }}
                        </span>
                    </td>
                    <td data-label="Actions">
                        @if ($person['editUrl'] || $person['canReset'] || $person['canDelete'] || ($person['canPhoto'] ?? false))
                            <div class="ft-centers-actions">
                                @if ($person['canPhoto'] ?? false)
                                    <button type="button" class="is-photo" wire:click="startPhotoUpdate('{{ $person['kind'] }}', {{ $person['id'] }})" title="Update Photo" aria-label="Update Photo">
                                        <svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14" aria-hidden="true"><path d="M4 5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-1.2l-.7-1.2A2 2 0 0 0 12.4 3H7.6a2 2 0 0 0-1.7.8L5.2 5H4Zm6 9a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7Z"/></svg>
                                    </button>
                                @endif
                                @if ($person['editUrl'])
                                    <a class="is-edit" href="{{ $person['editUrl'] }}">Edit</a>
                                @endif
                                @if ($person['canReset'])
                                    <button type="button" class="is-reset" wire:click="resetHierarchyPassword('{{ $person['kind'] }}', {{ $person['id'] }})" wire:confirm="This sets the password to the last 4 digits of the current mobile number. The Login ID is not changed.">Reset Password</button>
                                @endif
                                @if (auth()->user()?->isAdmin() && ! empty($person['userId']))
                                    <button type="button" class="is-reset" wire:click="startPasswordManagement({{ $person['userId'] }})" title="Password Management">Password Management</button>
                                    <button type="button" class="{{ ($person['deviceRegistrationRequired'] ?? true) ? 'is-device-on' : 'is-device-off' }}" wire:click="toggleAdminDeviceRegistration({{ $person['userId'] }})" wire:confirm="Change device registration for this user only?">
                                        {{ ($person['deviceRegistrationRequired'] ?? true) ? 'ON – Device Registration Required' : 'OFF – Device Registration Not Required' }}
                                    </button>
                                @endif
                                @if ($person['canDelete'])
                                    @if (($person['deleteMode'] ?? 'standard') === 'admin')
                                        <button type="button" class="is-danger" wire:click="reviewTeamDeletion('{{ $person['kind'] }}', {{ $person['id'] }})">Delete</button>
                                    @else
                                        <button type="button" class="is-danger" wire:click="deleteHierarchyUser('{{ $person['kind'] }}', {{ $person['id'] }})" wire:confirm="Permanently delete this user? This cannot be undone. Users with related records cannot be deleted.">Delete</button>
                                    @endif
                                @endif
                            </div>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
