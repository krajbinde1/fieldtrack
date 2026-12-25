<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-actions"><a href="{{ url('/admin/assets') }}">Back to Asset Dashboard</a></div>
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif

        @if ($asset_kind === '')
            <div class="ops-section">
                <button type="button" wire:click="chooseKind('general')" class="ops-card" style="display:block; width:100%; text-align:left; margin-bottom:8px;">General Asset</button>
                <button type="button" wire:click="chooseKind('domain_lab')" class="ops-card" style="display:block; width:100%; text-align:left;">Domain Lab Equipment</button>
            </div>
        @else
            <form wire:submit="registerAsset" class="ops-form">
                @if (empty($data['hide_center_dropdown']))
                    <div><label>Centre</label><select wire:model.live="center_id"><option value="">Select centre</option>@foreach ($data['centres'] ?? [] as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></div>
                @endif

                @if ($asset_kind === 'general')
                    <div><label>Asset Category</label><select wire:model="asset_category_id"><option value="">Select category</option>@foreach ($data['categories'] ?? [] as $category)@if (($category->code ?? '') !== 'LAB')<option value="{{ $category->id }}">{{ $category->name }}</option>@endif @endforeach</select></div>
                    <div><label>Asset Name</label><input wire:model="name"></div>
                    <div><label>Location</label><select wire:model="asset_location_id"><option value="">Select location</option>@foreach ($data['locations'] ?? [] as $location)<option value="{{ $location['id'] }}">{{ $location['name'] }}</option>@endforeach</select></div>
                    <div><label>Tracking Type</label><select wire:model.live="tracking_mode"><option value="individual">Individual</option><option value="bulk">Bulk</option></select></div>
                    <div><label>Quantity</label><input type="number" min="1" wire:model.live="quantity"></div>
                    @if ($tracking_mode === 'bulk')
                        <div><label>Working Quantity</label><input type="number" min="0" wire:model="working_quantity"></div>
                        <div><label>Non-Working Quantity</label><input type="number" min="0" wire:model="non_working_quantity"></div>
                        <div><label>Under Repair Quantity</label><input type="number" min="0" wire:model="under_repair_quantity"></div>
                    @else
                        <div><label>Condition</label><select wire:model="condition"><option value="working">Working</option><option value="non_working">Non-Working</option><option value="under_repair">Under Repair</option></select></div>
                    @endif
                    <div><label>Brand / Model</label><input wire:model="brand" placeholder="Brand"><input wire:model="model" placeholder="Model" style="margin-top:6px;"></div>
                    @if ($tracking_mode === 'individual' && (int) $quantity === 1)
                        <div><label>Serial Number</label><input wire:model="serial_number"></div>
                    @endif
                    @if ($tracking_mode === 'individual' && (int) $quantity > 1)
                        <div><label>Serial Numbers</label><textarea wire:model="serial_numbers" placeholder="One serial number per line"></textarea></div>
                    @endif
                @else
                    <div><label>Job Role</label><select wire:model.live="job_role"><option value="">Select Job Role</option>@foreach ($data['job_roles'] ?? [] as $role)<option value="{{ $role['job_role'] }}">{{ $role['job_role'] }}{{ !empty($role['qp_code']) ? ' · '.$role['qp_code'] : '' }}</option>@endforeach</select></div>
                    <div><label>Equipment</label><select wire:model.live="domain_lab_equipment_id"><option value="">Select equipment</option>@foreach ($data['approved_equipment'] ?? [] as $equipment)<option value="{{ $equipment['id'] }}" @disabled(!empty($equipment['already_registered']))>{{ $equipment['equipment_name'] }}{{ !empty($equipment['already_registered']) ? ' · already registered' : '' }}</option>@endforeach</select></div>
                    <div><label>Required Quantity</label><input value="{{ $required_quantity }}" disabled></div>
                    <div><label>Actual Available Quantity</label><input type="number" min="0" wire:model="actual_quantity"></div>
                    <div><label>Working Quantity</label><input type="number" min="0" wire:model="working_quantity"></div>
                    <div><label>Non-Working Quantity</label><input type="number" min="0" wire:model="non_working_quantity"></div>
                    <div><label>Under Repair Quantity</label><input type="number" min="0" wire:model="under_repair_quantity"></div>
                    <div><label>Lab Location</label><select wire:model="asset_location_id"><option value="">Select lab location</option>@foreach ($data['locations'] ?? [] as $location)<option value="{{ $location['id'] }}">{{ $location['name'] }}</option>@endforeach</select></div>
                @endif

                <div><label>Asset Photo</label><input type="file" wire:model="photo" accept="image/*"></div>
                <div><label>Remarks</label><input wire:model="remarks"></div>
                <div><label>&nbsp;</label><button type="submit">Save Asset</button></div>
            </form>
        @endif
    </div>
</x-filament-panels::page>
