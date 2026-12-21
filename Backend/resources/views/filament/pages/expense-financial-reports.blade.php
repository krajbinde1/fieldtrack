<x-filament-panels::page>
    <div class="space-y-4">
        <div class="grid gap-3 md:grid-cols-3">
            <label class="text-sm">Report
                <select wire:model.live="report" class="fi-input block w-full mt-1">
                    <option value="vendor_outstanding">Vendor Outstanding</option>
                    <option value="vendor_payments">Vendor Payment History</option>
                    <option value="asset_expenses">Asset / Capital Expenses</option>
                    <option value="operating_expenses">Revenue / Operating Expenses</option>
                    <option value="item_wise">Item-wise Expenses</option>
                </select>
            </label>
            <label class="text-sm">Center
                <select wire:model.live="centerId" class="fi-input block w-full mt-1">
                    <option value="">All centers</option>
                    @foreach ($this->centerOptions() as $center)
                        <option value="{{ $center->id }}">{{ $center->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">Vendor
                <select wire:model.live="vendorId" class="fi-input block w-full mt-1">
                    <option value="">All vendors</option>
                    @foreach ($this->vendorOptions() as $vendor)
                        <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">Classification
                <select wire:model.live="classification" class="fi-input block w-full mt-1">
                    <option value="">All</option>
                    <option value="asset">Asset</option>
                    <option value="operating">Operating</option>
                </select>
            </label>
            <label class="text-sm">Expense category code
                <input type="text" wire:model.live="category" class="fi-input block w-full mt-1" placeholder="e.g. office_expenses" />
            </label>
            <label class="text-sm">Payment status
                <select wire:model.live="paymentStatus" class="fi-input block w-full mt-1">
                    <option value="">All</option>
                    <option value="unpaid">Unpaid</option>
                    <option value="paid">Paid</option>
                </select>
            </label>
            <label class="text-sm">From date
                <input type="date" wire:model.live="from" class="fi-input block w-full mt-1" />
            </label>
            <label class="text-sm">To date
                <input type="date" wire:model.live="to" class="fi-input block w-full mt-1" />
            </label>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-filament::button tag="a" href="{{ $this->exportUrl('pdf') }}" color="gray" icon="heroicon-o-document">PDF</x-filament::button>
            <x-filament::button tag="a" href="{{ $this->exportUrl('xlsx') }}" color="gray" icon="heroicon-o-table-cells">Excel</x-filament::button>
        </div>
        @php($data = $this->reportData())
        <h2 class="text-lg font-semibold">{{ $data['title'] }}</h2>
        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="min-w-full text-sm">
                <thead>
                <tr class="bg-gray-50 dark:bg-gray-800">
                    @foreach ($data['columns'] as $column)
                        <th class="px-3 py-2 text-left font-semibold">{{ $column }}</th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @forelse ($data['rows'] as $row)
                    <tr class="border-t border-gray-100 dark:border-gray-800">
                        @foreach ($row as $cell)
                            <td class="px-3 py-2 whitespace-nowrap">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ max(count($data['columns']), 1) }}" class="px-3 py-6 text-center text-gray-500">No rows for the selected filters.</td></tr>
                @endforelse
                </tbody>
                @if (!empty($data['totals']))
                    <tfoot>
                    <tr class="border-t font-semibold bg-gray-50 dark:bg-gray-900">
                        @foreach ($data['totals'] as $cell)
                            <td class="px-3 py-2">{{ $cell }}</td>
                        @endforeach
                    </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</x-filament-panels::page>