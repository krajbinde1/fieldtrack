<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="sn-admin-hub-kpis">
            @foreach (($data['summary'] ?? []) as $label => $value)
                <div><span>{{ $label }}</span><strong>{{ $value }}</strong></div>
            @endforeach
        </div>
        <div class="ops-actions">
            @if (!empty($data['can_manage']))
                <a href="{{ url('/admin/assets/register/create') }}">+ Add Asset</a>
            @endif
            <a href="{{ url('/admin/assets/qr-bulk') }}">Bulk QR Code Sticker Printing</a>
            <a href="{{ url('/admin/assets/qr') }}?search=1">Scan or Search Asset</a>
        </div>
        <form class="ops-form" wire:submit.prevent="$refresh">
            <div><label>Search</label><input wire:model.live="search" placeholder="Asset ID, name, serial or location"></div>
            <div><label>Project</label><select wire:model.live="scheme_id"><option value="">All projects</option>@foreach ($data['projects'] ?? [] as $project)<option value="{{ $project->id }}">{{ $project->name }}</option>@endforeach</select></div>
            <div><label>Centre</label><select wire:model.live="center_id"><option value="">All assigned centres</option>@foreach ($data['centres'] ?? [] as $centre)<option value="{{ $centre->id }}">{{ $centre->name }}</option>@endforeach</select></div>
            <div><label>Category</label><select wire:model.live="asset_category_id"><option value="">All categories</option>@foreach ($data['categories'] ?? [] as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></div>
            <div><label>Location</label><select wire:model.live="asset_location_id"><option value="">All locations</option>@foreach ($data['locations'] ?? [] as $location)<option value="{{ $location['id'] }}">{{ $location['name'] }}</option>@endforeach</select></div>
            <div><label>Condition</label><select wire:model.live="condition"><option value="">All conditions</option><option value="working">Working</option><option value="non_working">Non-Working</option><option value="under_repair">Under Repair</option></select></div>
            <div><label>Asset status</label><select wire:model.live="allocation_status"><option value="">All statuses</option><option value="available">Available</option><option value="allocated">Allocated</option></select></div>
        </form>
        @if ($message)<div class="ops-ok">{{ $message }}</div>@endif
        <div class="ops-section">
            <table class="ops-table">
                <thead>
                    <tr>
                        <th>Asset ID</th>
                        <th>Asset Name</th>
                        <th>Category</th>
                        <th>Quantity</th>
                        <th>Centre</th>
                        <th>Location</th>
                        <th>Condition</th>
                        <th>Available Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($data['assets'] ?? [] as $asset)
                        <tr>
                            <td>{{ $asset['unique_asset_id'] }}</td>
                            <td>{{ $asset['name'] }}</td>
                            <td>{{ $asset['category'] ?? '—' }}</td>
                            <td>{{ $asset['quantity'] }}</td>
                            <td>{{ $asset['centre'] }}</td>
                            <td>{{ $asset['location'] ?? '—' }}</td>
                            <td><span class="ops-badge" style="background: {{ $asset['condition_style']['background'] ?? '#E8EDF0' }}; color: {{ $asset['condition_style']['color'] ?? '#566773' }};">{{ $asset['condition_style']['label'] ?? $asset['condition'] }}</span></td>
                            <td>
                                <a href="{{ url('/admin/assets/qr?asset='.$asset['id']) }}">View QR</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8">No assets are registered for the assigned centres.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if (!empty($data['can_configure']))
            <div class="ops-section">
                <h2>Asset Category Master</h2>
                <form wire:submit="saveCategory" class="ops-form">
                    <div><label>Category Name</label><input wire:model="category_name"></div>
                    <div><label>&nbsp;</label><button type="submit">{{ $category_edit_id ? 'Update Category' : 'Add Category' }}</button></div>
                </form>
                <table class="ops-table">
                    <thead><tr><th>Category</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                        @foreach ($data['all_categories'] ?? [] as $category)
                            <tr>
                                <td>{{ $category->name }}</td>
                                <td>{{ $category->is_active ? 'Active' : 'Inactive' }}</td>
                                <td>
                                    <button type="button" wire:click="editCategory({{ $category->id }})">Edit</button>
                                    @if ($category->is_active)
                                        <button type="button" wire:click="deactivateCategory({{ $category->id }})">Deactivate</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if (!empty($data['can_manage_locations']))
            <div class="ops-section">
                <h2>Centre Location Master</h2>
                <form wire:submit="saveLocation" class="ops-form">
                    <div><label>Centre</label><select wire:model.live="center_id"><option value="">Select centre</option>@foreach ($data['centres'] ?? [] as $centre)<option value="{{ $centre->id }}">{{ $centre->name }}</option>@endforeach</select></div>
                    <div><label>Location Type</label><select wire:model="location_type">@foreach ($data['location_types'] ?? [] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                    <div><label>Location Name</label><input wire:model="location_name" placeholder="Classroom 01"></div>
                    <div><label>&nbsp;</label><button type="submit">Save Location</button></div>
                </form>
                <table class="ops-table">
                    <thead><tr><th>Location</th><th>Type</th></tr></thead>
                    <tbody>
                        @forelse ($data['locations'] ?? [] as $location)
                            <tr><td>{{ $location['name'] }}</td><td>{{ $location['location_type_label'] }}</td></tr>
                        @empty
                            <tr><td colspan="2">No locations are saved for the selected centre.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
