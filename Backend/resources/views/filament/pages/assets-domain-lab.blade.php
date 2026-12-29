<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        @if (!empty($data['can_register']))
            <div class="ops-actions"><a href="{{ url('/admin/assets/register/create?kind=domain_lab') }}">+ Add Asset</a></div>
        @endif
        <form class="ops-form" wire:submit.prevent="$refresh">
            @if (empty($data['hide_center_dropdown']))
                <div><label>Centre</label><select wire:model.live="center_id"><option value="">All assigned centres</option>@foreach ($data['centres'] ?? [] as $centre)<option value="{{ $centre->id }}">{{ $centre->name }}</option>@endforeach</select></div>
            @endif
            <div><label>Job Role</label><select wire:model.live="job_role"><option value="">All Job Roles</option>@foreach ($data['job_roles'] ?? [] as $role)<option value="{{ $role['job_role'] }}">{{ $role['job_role'] }}</option>@endforeach</select></div>
        </form>
        @if ($message)<div class="ops-ok">{{ $message }}</div>@endif
        @if ($edit_id)
            <form wire:submit="updateEquipment" class="ops-form">
                <div><label>Actual Available Quantity</label><input type="number" min="0" wire:model="actual_quantity"></div>
                <div><label>Working Quantity</label><input type="number" min="0" wire:model="working_quantity"></div>
                <div><label>Non-Working Quantity</label><input type="number" min="0" wire:model="non_working_quantity"></div>
                <div><label>Under Repair Quantity</label><input type="number" min="0" wire:model="under_repair_quantity"></div>
                <div><label>&nbsp;</label><button type="submit">Update Quantity and Condition</button></div>
            </form>
        @endif
        <table class="ops-table">
            <thead>
                <tr>
                    <th>Center</th>
                    <th>Domain</th>
                    <th>Equipment Name</th>
                    <th>Required</th>
                    <th>Actual</th>
                    <th>Working</th>
                    <th>Non-Working</th>
                    <th>Under Repair</th>
                    <th>Physical Shortage</th>
                    <th>Working Shortage</th>
                    <th>Last Verified</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($data['rows'] ?? [] as $row)
                    <tr>
                        <td>{{ $row['centre'] }}</td>
                        <td>{{ $row['job_role'] }}</td>
                        <td>{{ $row['equipment_name'] }}</td>
                        <td>{{ $row['required_quantity'] }}</td>
                        <td>{{ $row['actual_quantity'] }}</td>
                        <td>{{ $row['working_quantity'] }}</td>
                        <td>{{ $row['non_working_quantity'] }}</td>
                        <td>{{ $row['under_repair_quantity'] }}</td>
                        <td>{{ $row['physical_shortage'] }}</td>
                        <td>{{ $row['working_shortage'] }}</td>
                        <td>{{ $row['last_verified_at'] ?: '—' }}</td>
                        <td>{{ $row['status'] }}</td>
                        <td>
                            @if (!empty($data['can_update_physical']))
                                <button type="button" wire:click="editEquipment({{ $row['id'] }})">Update Quantity and Condition</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="13">No Domain Lab Equipment is registered for the selected centre.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
