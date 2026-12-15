<x-filament-panels::page>
    @include('filament.partials.wallet-page-styles')
    @if (auth()->user()?->isCenterManager())
        <form wire:submit="submit" class="ft-wallet-filters">
            <label class="text-sm">Center
                <select wire:model="center_id">
                    @foreach ($this->centers() as $center)
                        <option value="{{ $center['id'] }}">{{ $center['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">Return amount
                <input wire:model="amount">
            </label>
            <label class="text-sm">Return date
                <input type="date" wire:model="return_date">
            </label>
            <label class="text-sm">Payment mode
                <select wire:model="payment_mode">
                    <option value="cash">Cash</option>
                    <option value="bank_transfer">Bank Transfer</option>
                    <option value="upi">UPI</option>
                    <option value="cheque">Cheque</option>
                    <option value="other">Other</option>
                </select>
            </label>
            <label class="text-sm">Reference
                <input wire:model="payment_reference">
            </label>
            <label class="text-sm">Remarks
                <input wire:model="remarks">
            </label>
            <div>
                <x-filament::button type="submit">Submit fund return</x-filament::button>
            </div>
        </form>
    @endif

    <div class="ft-wallet-table-wrap">
        <table class="ft-wallet-table">
            <thead>
                <tr>
                    <th>Date</th><th>Center</th><th>Amount</th><th>Status</th><th>Requested by</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->returns() as $return)
                    <tr>
                        <td>{{ $return->return_date?->format('d M Y') }}</td>
                        <td>{{ $return->center?->name }}</td>
                        <td>₹{{ number_format((float) $return->amount, 2) }}</td>
                        <td>{{ ucfirst($return->status) }}</td>
                        <td>{{ $return->requestedBy?->name }}</td>
                        <td>
                            @if (auth()->user()?->isAdmin() && $return->status === 'pending')
                                <button wire:click="confirm({{ $return->id }})" class="ft-wallet-credit" type="button">Confirm</button>
                                <button wire:click="reject({{ $return->id }})" class="ft-wallet-debit" type="button" style="margin-left:12px;">Reject</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="ft-wallet-muted" colspan="6">No fund returns yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
