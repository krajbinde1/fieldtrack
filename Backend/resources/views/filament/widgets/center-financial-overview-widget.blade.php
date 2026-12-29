@php
    $data = $this->overview();
@endphp
<div class="fi-wi-widget space-y-2.5">
    <div class="flex flex-wrap items-end gap-2">
        <label class="text-xs font-medium text-gray-700 dark:text-gray-200">
            Period
            <select wire:model.live="period" class="fi-input block w-full mt-0.5 min-w-[10rem] text-sm py-1.5">
                <option value="this_month">This Month</option>
                <option value="last_month">Last Month</option>
                <option value="financial_year">Financial Year</option>
                <option value="all_time">All Time</option>
                <option value="custom">Custom Range</option>
            </select>
        </label>
        @if ($period === 'custom')
            <label class="text-xs">From
                <input type="date" wire:model.live="from" class="fi-input block mt-0.5 text-sm py-1.5" />
            </label>
            <label class="text-xs">To
                <input type="date" wire:model.live="to" class="fi-input block mt-0.5 text-sm py-1.5" />
            </label>
        @endif
        @if (! empty($data['center_name']))
            <div class="text-xs text-gray-500 dark:text-gray-400 ml-auto">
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
        @php
            $net = (float) ($data['net_profit_loss'] ?? 0);
            if ($net > 0) {
                $plAmountClass = 'text-emerald-700 dark:text-emerald-300';
                $plBgClass = 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-100 dark:border-emerald-900';
                $plAmount = '+₹'.number_format($net, 2);
            } elseif ($net < 0) {
                $plAmountClass = 'text-red-700 dark:text-red-300';
                $plBgClass = 'bg-red-50 dark:bg-red-950/40 border-red-100 dark:border-red-900';
                $plAmount = '-₹'.number_format(abs($net), 2);
            } else {
                $plAmountClass = 'text-slate-600 dark:text-slate-300';
                $plBgClass = 'bg-slate-50 dark:bg-slate-900 border-slate-200 dark:border-slate-700';
                $plAmount = '₹'.number_format(0, 2);
            }
        @endphp

        <div class="grid grid-cols-2 gap-2">
            <div class="rounded-xl border border-emerald-100 bg-emerald-50 p-2.5 dark:border-emerald-900 dark:bg-emerald-950/40">
                <div class="text-xs font-semibold text-emerald-800 dark:text-emerald-200">Total Income</div>
                <div class="mt-0.5 text-lg font-bold tabular-nums text-emerald-900 dark:text-emerald-100 truncate" title="₹{{ number_format((float) $data['total_income'], 2) }}">
                    ₹{{ number_format((float) $data['total_income'], 2) }}
                </div>
            </div>
            <a href="{{ \App\Filament\Pages\ExpenseFinancialReports::getUrl() }}?center_id={{ $data['center_id'] }}&from={{ $data['from'] }}&to={{ $data['to'] }}" class="rounded-xl border border-red-100 bg-red-50 p-2.5 dark:border-red-900 dark:bg-red-950/40">
                <div class="text-xs font-semibold text-red-800 dark:text-red-200">Total Expenses</div>
                <div class="mt-0.5 text-lg font-bold tabular-nums text-red-900 dark:text-red-100 truncate" title="₹{{ number_format((float) ($data['total_expenses_including_interest'] ?? $data['total_expenses']), 2) }}">
                    ₹{{ number_format((float) ($data['total_expenses_including_interest'] ?? $data['total_expenses']), 2) }}
                </div>
                <div class="mt-0.5 text-[11px] leading-tight text-red-700">Original Expenses: ₹{{ number_format((float) ($data['original_expenses'] ?? $data['total_expenses']), 2) }}</div>
                <div class="text-[11px] leading-tight text-red-700">Accrued Interest: ₹{{ number_format((float) ($data['accrued_interest'] ?? 0), 2) }}</div>
                <div class="text-[11px] leading-tight text-red-700">Interest as of {{ $data['interest_as_of'] ?? now('Asia/Kolkata')->toDateString() }}</div>
            </a>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-2.5 dark:border-slate-700 dark:bg-slate-900/80">
                <div class="text-xs font-semibold text-slate-700 dark:text-slate-200">Asset Expenses</div>
                <div class="mt-0.5 text-base font-bold tabular-nums truncate" title="₹{{ number_format((float) $data['asset_expenses'], 2) }}">
                    ₹{{ number_format((float) $data['asset_expenses'], 2) }}
                </div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-2.5 dark:border-slate-700 dark:bg-slate-900/80">
                <div class="text-xs font-semibold text-slate-700 dark:text-slate-200">Operating Expenses</div>
                <div class="mt-0.5 text-base font-bold tabular-nums truncate" title="₹{{ number_format((float) $data['operating_expenses'], 2) }}">
                    ₹{{ number_format((float) $data['operating_expenses'], 2) }}
                </div>
                <div class="mt-0.5 text-[11px] leading-tight text-slate-500">Payroll + items ₹{{ number_format((float) $data['operating_expense_items'], 2) }}</div>
            </div>
            <div @class([
                'col-span-2 rounded-xl border p-2.5',
                $plBgClass,
            ])>
                <div class="text-xs font-semibold text-slate-700 dark:text-slate-200">Profit / Loss</div>
                <div @class([
                    'mt-0.5 text-xl font-extrabold tabular-nums truncate',
                    $plAmountClass,
                ]) title="{{ $plAmount }}">
                    {{ $plAmount }}
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-1.5 text-xs">
            <span class="rounded-md bg-amber-50 px-2 py-1 text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                Outstanding: ₹{{ number_format((float) ($data['outstanding_payments'] ?? 0), 2) }}
            </span>
            @if ((float) ($data['unclassified_expense_amount'] ?? 0) > 0)
                <span class="rounded-md bg-orange-50 px-2 py-1 text-orange-900 dark:bg-orange-950 dark:text-orange-100">
                    Unclassified (operating): ₹{{ number_format((float) $data['unclassified_expense_amount'], 2) }}
                </span>
            @endif
        </div>

        <div class="flex flex-wrap gap-1.5 pt-0.5">
            <x-filament::button tag="a" href="{{ $data['pdf_url'] }}" size="sm" color="gray" icon="heroicon-o-document-arrow-down">PDF</x-filament::button>
            <x-filament::button tag="a" href="{{ $data['excel_url'] }}" size="sm" color="gray" icon="heroicon-o-table-cells">Excel</x-filament::button>
            <x-filament::button tag="a" href="{{ \App\Filament\Pages\ManageCenterIncomes::getUrl() }}" size="sm" color="primary" icon="heroicon-o-banknotes">Manage income</x-filament::button>
        </div>
    @endif
</div>