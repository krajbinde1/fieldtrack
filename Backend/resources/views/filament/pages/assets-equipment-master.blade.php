<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        @if ($message)<div class="ops-ok">{{ $message }}</div>@endif
        <form wire:submit="saveMaster" class="ops-form">
            <div><label>Job Role / Trade</label><input wire:model="job_role"></div>
            <div><label>QP Code</label><input wire:model="qp_code"></div>
            <div><label>Equipment Name</label><input wire:model="equipment_name"></div>
            <div><label>Equipment Specification</label><input wire:model="specification"></div>
            <div><label>Required Quantity</label><input type="number" min="1" wire:model="required_quantity"></div>
            <div><label>Unit</label><input wire:model="unit"></div>
            <div><label>Training Capacity</label><input type="number" min="1" wire:model="training_capacity"></div>
            <div><label>&nbsp;</label><button type="submit">{{ $edit_id ? 'Update Equipment' : 'Add Equipment' }}</button></div>
        </form>
        <form wire:submit="importMasters" class="ops-form">
            <div><label>Import Excel</label><input type="file" wire:model="import_file" accept=".xlsx,.xls,.csv"></div>
            <div><label>&nbsp;</label><button type="submit">Import Equipment List</button></div>
        </form>
        <table class="ops-table">
            <thead>
                <tr>
                    <th>Job Role / Trade</th>
                    <th>QP Code</th>
                    <th>Equipment Name</th>
                    <th>Specification</th>
                    <th>Required Quantity</th>
                    <th>Unit</th>
                    <th>Capacity</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($data['rows'] ?? [] as $row)
                    <tr>
                        <td>{{ $row['job_role'] }}</td>
                        <td>{{ $row['qp_code'] ?: '—' }}</td>
                        <td>{{ $row['equipment_name'] }}</td>
                        <td>{{ $row['specification'] ?: '—' }}</td>
                        <td>{{ $row['required_quantity'] }}</td>
                        <td>{{ $row['unit'] }}</td>
                        <td>{{ $row['training_capacity'] ?: '—' }}</td>
                        <td>{{ !empty($row['is_active']) ? 'Active' : 'Inactive' }}</td>
                        <td>
                            <button type="button" wire:click="editMaster({{ $row['id'] }})">Edit</button>
                            @if (!empty($row['is_active']))
                                <button type="button" wire:click="deactivateMaster({{ $row['id'] }})">Deactivate</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9">No approved equipment lists are saved.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
