<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $metrics = $data['metrics'] ?? []; @endphp
    <div class="ops-wrap">
        <div class="ops-note">Individually tracked assets receive a stable Unique Asset ID and QR identity. Bulk items keep quantity by location. {{ $data['note'] ?? '' }}</div>
        <div class="ops-kpis">
            @foreach ($metrics as $key => $value)
                <div class="ops-kpi"><span>{{ str_replace('_', ' ', $key) }}</span><strong>{{ is_scalar($value) ? $value : '—' }}</strong></div>
            @endforeach
        </div>
        <div class="ops-actions"><a href="{{ url('/admin/assets/qr-bulk') }}">Bulk QR Code Sticker Printing</a></div>
        @if (!empty($data['can_manage']))
            <form wire:submit="registerAsset" class="ops-form">
                <div><label>Centre</label><select wire:model="center_id"><option value="">Select centre</option>@foreach ($data['centres'] ?? [] as $centre)<option value="{{ $centre->id }}">{{ $centre->name }}</option>@endforeach</select></div>
                <div><label>Category</label><select wire:model="asset_category_id"><option value="">Select category</option>@foreach ($data['categories'] ?? [] as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></div>
                <div><label>Tracking Mode</label><select wire:model="tracking_mode"><option value="individual">Individually Tracked</option><option value="bulk">Bulk Quantity</option></select></div>
                <div><label>Asset Name</label><input wire:model="name"></div>
                <div><label>Brand</label><input wire:model="brand"></div>
                <div><label>Model</label><input wire:model="model"></div>
                <div><label>Serial Number</label><input wire:model="serial_number"></div>
                <div><label>Quantity</label><input type="number" wire:model="quantity"></div>
                <div><label>Location</label><input wire:model="location"></div>
                <div><label>Purchase Date</label><input type="date" wire:model="purchased_on"></div>
                <div><label>Purchase Amount</label><input wire:model="purchase_amount"></div>
                <div><label>Supplier</label><input wire:model="supplier"></div>
                <div><label>Warranty Expiry</label><input type="date" wire:model="warranty_expires_on"></div>
                <div><label>Condition</label><select wire:model="condition"><option value="working">Working</option><option value="non_working">Non-Working</option><option value="under_repair">Under Repair</option></select></div>
                <div><label>Remarks</label><input wire:model="remarks"></div>
                <div><label>&nbsp;</label><button type="submit">Register Asset</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @forelse ($data['assets'] ?? [] as $asset)
                <div class="ops-card">
                    <strong>{{ $asset['name'] }}</strong>
                    <p>{{ $asset['unique_asset_id'] }} · {{ $asset['centre'] }}</p>
                    <p>{{ $asset['location'] ?? '—' }} · Qty {{ $asset['quantity'] }} · Available {{ $asset['available_quantity'] }}</p>
                    <span class="ops-badge" style="background: {{ $asset['condition_style']['background'] ?? '#E8EDF0' }}; color: {{ $asset['condition_style']['color'] ?? '#566773' }};">{{ $asset['condition'] }}</span>
                    <p>Allocation: {{ $asset['allocation_status'] }} · Transfer: {{ $asset['transfer_status'] }} · {{ $asset['lifecycle'] }}</p>
                    @if (($asset['tracking_mode'] ?? '') === 'individual')
                        <p><a href="{{ url('/admin/assets/qr?asset='.$asset['id']) }}">View Asset QR Code</a></p>
                    @endif
                </div>
            @empty
                <div class="ops-card">No assets are registered for the assigned centres.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
