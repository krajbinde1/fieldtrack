@php($data = $this->overview())
<div class="fi-wi-widget space-y-4">
    <div class="flex flex-wrap items-end gap-3">
        <label class="text-sm font-medium text-gray-700 dark:text-gray-200">
            Period
            <select wire:model.live="period" class="fi-input block w-full mt-1 min-w-[11rem]">
                <option value="this_month">This Month</option>
                <option value="last_month">Last Month</option>
                <option value="financial_year">Financial Year</option>
                <option value="all_time">All Time</option>
                <option value="custom">Custom Range</option>
            </select>
        </label>
        @if ($period === 'custom')
            <label class="text-sm">From
                <input type="date" wire:model.live="from" class="fi-input block mt-1" />
            </label>
            <label class="text-sm">To
                <input type="date" wire:model.live="to" class="fi-input block mt-1" />
            </label>
        @endif
        @if (! empty($data['center_name']))
            <div class="text-sm text-gray-500 dark:text-gray-400 ml-auto">
                {{ $data['center_name'] }}
                @if (! empty($data['from']) && ! empty($data['to']))
                    · {{ $data['from'] }} – {{ $data['to'] }}
                @endif
            </div>
        @endif
    </div>

    @if ($data === [])
        <p class="text-sm text-gray-500">Select a center to view financial overview.</p>
    @else
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-900 dark:bg-emerald-950/40">
                <div class="text-sm font-semibold text-emerald-800 dark:text-emerald-200">Total Income</div>
                <div class="mt-1 text-2xl font-bold text-emerald-900 dark:text-emerald-100">₹{{ number_format((float) $data['total_income'], 2) }}</div>
            </div>
            <div class="rounded-2xl border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/40">
                <div class="text-sm font-semibold text-red-800 dark:text-red-200">Total Expenses</div>
                <div class="mt-1 text-2xl font-bold text-red-900 dark:text-red-100">₹{{ number_format((float) $data['total_expenses'], 2) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">Asset Expenses</div>
                <div class="mt-1 text-xl font-bold">₹{{ number_format((float) $data['asset_expenses'], 2) }}</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">Operating Expenses</div>
                <div class="mt-1 text-xl font-bold">₹{{ number_format((float) $data['operating_expenses'], 2) }}</div>
                <div class="mt-1 text-xs text-slate-500">Includes payroll salary · Items ₹{{ number_format((float) $data['operating_expense_items'], 2) }}</div>
            </div>
            @php
                $net = (float) ($data['net_profit_loss'] ?? 0);
                $breakEven = ! empty($data['is_break_even']);
                $profit = ! $breakEven && $net > 0;
                $loss = ! $breakEven && $net < 0;
            @endphp
            <div @class([
                'rounded-2xl border p-4 sm:col-span-2 xl:col-span-1',
                'border-emerald-300 bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-900/50' => $profit,
                'border-red-300 bg-red-100 dark:border-red-800 dark:bg-red-900/50' => $loss,
                'border-slate-300 bg-slate-100 dark:border-slate-600 dark:bg-slate-800' => $breakEven,
            ])>
                <div class="text-sm font-semibold">
                    @if ($profit) Net Profit @elseif ($loss) Net Loss @else Break-even @endif
                </div>
                <div class="mt-1 text-3xl font-extrabold">₹{{ number_format(abs($net), 2) }}</div>
                <div class="mt-1 text-sm">
                    Margin:
                    @if ($data['profit_loss_margin'] === null)
                        —
                    @else
                        {{ number_format((float) $data['profit_loss_margin'], 2) }}%
                    @endif
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2 text-sm">
            <span class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                Outstanding payments: ₹{{ number_format((float) ($data['outstanding_payments'] ?? 0), 2) }}
            </span>
            @if ((float) ($data['unclassified_expense_amount'] ?? 0) > 0)
                <span class="rounded-lg bg-orange-50 px-3 py-2 text-orange-900 dark:bg-orange-950 dark:text-orange-100">
                    Unclassified expenses (in operating): ₹{{ number_format((float) $data['unclassified_expense_amount'], 2) }}
                </span>
            @endif
        </div>

        <div class="flex flex-wrap gap-2">
            <x-filament::button tag="a" href="{{ $data['pdf_url'] }}" color="gray" icon="heroicon-o-document-arrow-down">PDF</x-filament::button>
            <x-filament::button tag="a" href="{{ $data['excel_url'] }}" color="gray" icon="heroicon-o-table-cells">Excel</x-filament::button>
            <x-filament::button tag="a" href="{{ \App\Filament\Pages\ManageCenterIncomes::getUrl() }}" color="primary" icon="heroicon-o-banknotes">Manage income</x-filament::button>
        </div>
    @endif
</div>