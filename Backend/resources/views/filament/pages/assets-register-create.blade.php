<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $centre = collect($data['centres'] ?? [])->firstWhere('id', $center_id); @endphp
    <div class="ops-wrap">
        <div class="ops-actions"><a href="{{ url('/admin/assets/register') }}">Back to Asset Register</a></div>
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <form wire:submit="registerAsset" class="ops-form">
            <div><label>Asset Source</label><select wire:model.live="asset_source"><option value="manual">Existing Asset / Manual Entry</option><option value="expense">From Expense Claim</option></select></div>
            @if ($asset_source === 'expense')
                <div><label>Paid or Settled Asset Expense Claim</label><select wire:model.live="expense_claim_id"><option value="">Select claim</option>@foreach ($data['expense_claims'] ?? [] as $claim)<option value="{{ $claim['id'] }}">{{ $claim['claim_number'] }} · {{ $claim['centre'] }} · Remaining ₹{{ $claim['remaining_amount'] }}</option>@endforeach</select></div>
            @endif
            <div><label>Project</label><input value="{{ $centre?->scheme?->name ?? '—' }}" disabled></div>
            <div><label>Centre</label><select wire:model.live="center_id"><option value="">Select centre</option>@foreach ($data['centres'] ?? [] as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></div>
            <div><label>Asset Category</label><select wire:model="asset_category_id"><option value="">Select category</option>@foreach ($data['categories'] ?? [] as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></div>
            <div><label>Asset Name</label><input wire:model="name"></div>
            <div><label>Location</label><select wire:model="asset_location_id"><option value="">Select location</option>@foreach ($data['locations'] ?? [] as $location)<option value="{{ $location['id'] }}">{{ $location['name'] }}</option>@endforeach</select></div>
            <div><label>Tracking Type</label><select wire:model.live="tracking_mode"><option value="individual">Individually Tracked</option><option value="bulk">Bulk Quantity</option></select></div>
            <div><label>Quantity</label><input type="number" min="1" wire:model.live="quantity"></div>
            <div><label>Brand</label><input wire:model="brand"></div>
            <div><label>Model</label><input wire:model="model"></div>
            @if ($tracking_mode === 'individual' && (int) $quantity === 1)
                <div><label>Serial Number</label><input wire:model="serial_number"></div>
            @endif
            @if ($tracking_mode === 'individual' && (int) $quantity > 1)
                <div><label>Serial Numbers</label><textarea wire:model="serial_numbers" placeholder="One serial number per line"></textarea></div>
            @endif
            @if ($asset_source === 'manual')
                <div><label>Purchase Date</label><input type="date" wire:model="purchased_on"></div>
                <div><label>Total Purchase Amount</label><input wire:model="purchase_amount"></div>
                <div><label>Supplier</label><input wire:model="supplier"></div>
                <div><label>Invoice / Expense Claim Reference</label><input wire:model="invoice_reference"></div>
            @else
                <div><label>Purchase Date</label><input value="{{ $purchased_on }}" disabled></div>
                <div><label>Total Purchase Amount</label><input wire:model="purchase_amount"></div>
                <div><label>Supplier</label><input value="{{ $supplier }}" disabled></div>
                <div><label>Invoice / Expense Claim Reference</label><input value="{{ $invoice_reference }}" disabled></div>
            @endif
            <div><label>Warranty Expiry</label><input type="date" wire:model="warranty_expires_on"></div>
            @if ($tracking_mode === 'bulk')
                <div><label>Working Quantity</label><input type="number" min="0" wire:model="working_quantity"></div>
                <div><label>Non-Working Quantity</label><input type="number" min="0" wire:model="non_working_quantity"></div>
                <div><label>Under Repair Quantity</label><input type="number" min="0" wire:model="under_repair_quantity"></div>
            @else
                <div><label>Asset Condition</label><select wire:model="condition"><option value="working">Working</option><option value="non_working">Non-Working</option><option value="under_repair">Under Repair</option></select></div>
            @endif
            <div><label>SOP Reference</label><select wire:model="sop_form"><option value="">Select if applicable</option>@foreach ($data['sop_forms'] ?? [] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
            <div><label>Asset Photo</label><input type="file" wire:model="photo" accept="image/*"></div>
            <div><label>Invoice Attachment</label><input type="file" wire:model="invoice"></div>
            <div><label>Remarks</label><input wire:model="remarks"></div>
            <div><label>&nbsp;</label><button type="submit">Save Asset</button></div>
        </form>
    </div>
</x-filament-panels::page>
