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
                    <td data-label="Employee Name"><span class="ft-centers-person">{{ $person['name'] }}</span></td>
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
                        @if ($person['editUrl'] || $person['canReset'] || $person['canDelete'])
                            <div class="ft-centers-actions">
                                @if ($person['editUrl'])
                                    <a class="is-edit" href="{{ $person['editUrl'] }}">Edit</a>
                                @endif
                                @if ($person['canReset'])
                                    <button type="button" class="is-reset" wire:click="resetHierarchyPassword('{{ $person['kind'] }}', {{ $person['id'] }})" wire:confirm="This sets the password to the last 4 digits of the current mobile number. The Login ID is not changed.">Reset Password</button>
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
