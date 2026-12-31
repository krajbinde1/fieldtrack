<x-filament-panels::page>
    @php
        $board = $this->board();
        $summary = $board['summary'] ?? [];
        $query = $this->reportQuery();
        $net = (string) ($summary['net_profit_loss'] ?? '0.00');
        $loss = (bool) ($summary['is_loss'] ?? false);
    @endphp

    <style>
        .sn-fr { display: grid; gap: 12px; }
        .sn-fr-hero { border-radius: 16px; padding: 16px 18px; color: #fff; background: linear-gradient(135deg, #0B2D6B 0%, #0D6EFD 62%, #00C2A8 100%); }
        .sn-fr-hero h2 { margin: 0; font-size: 20px; font-weight: 700; }
        .sn-fr-hero p { margin: 4px 0 0; font-size: 13px; opacity: .9; }
        .sn-fr-toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; }
        .sn-fr-toolbar label { font-size: 12px; font-weight: 600; color: #334155; }
        .sn-fr-toolbar select, .sn-fr-toolbar input { display: block; margin-top: 4px; border: 1px solid #cbd5e1; border-radius: 10px; padding: 7px 10px; background: #fff; min-width: 150px; }
        .sn-fr-tabs { display: flex; gap: 6px; }
        .sn-fr-tabs button { border: 0; background: #fff; border-radius: 999px; padding: 8px 14px; font-weight: 700; color: #475569; box-shadow: 0 1px 2px rgba(15,23,42,.06); }
        .sn-fr-tabs button.is-active { background: #0B2D6B; color: #fff; }
        .sn-fr-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .sn-fr-card { display: block; background: #fff; border-radius: 14px; padding: 14px 16px; box-shadow: 0 1px 3px rgba(15,23,42,.08); text-decoration: none; color: inherit; }
        .sn-fr-card span { display: block; font-size: 12px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #64748b; }
        .sn-fr-card strong { display: block; margin-top: 6px; font-size: 22px; }
        .sn-fr-card small { display: block; margin-top: 4px; color: #64748b; }
        .sn-fr-card.is-income, .sn-fr-card.is-budget { background: #ecfdf5; }
        .sn-fr-card.is-income strong, .sn-fr-card.is-budget strong { color: #047857; }
        .sn-fr-card.is-expense strong, .sn-fr-card.is-loss strong { color: #b91c1c; }
        .sn-fr-card.is-profit strong { color: #047857; }
        .sn-fr-card.is-fund { background: #eff6ff; }
        .sn-fr-card.is-fund strong { color: #1e3a8a; }
        .sn-fr-card.is-interest { background: #fffbeb; }
        .sn-fr-card.is-interest strong { color: #b45309; }
        .sn-fr-wide { grid-column: 1 / -1; }
        .sn-fr-rows { background: #fff; border-radius: 14px; box-shadow: 0 1px 3px rgba(15,23,42,.08); overflow: hidden; }
        .sn-fr-rows a, .sn-fr-rows div.row { display: flex; justify-content: space-between; gap: 12px; padding: 12px 16px; border-top: 1px solid #f1f5f9; text-decoration: none; color: inherit; }
        .sn-fr-rows a:first-child, .sn-fr-rows div.row:first-child { border-top: 0; }
        .sn-fr-nav { display: flex; justify-content: space-between; align-items: center; background: #fff; border-radius: 14px; padding: 12px 16px; box-shadow: 0 1px 3px rgba(15,23,42,.08); text-decoration: none; color: #0f172a; font-weight: 700; }
        .sn-fr-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .sn-fr-actions a { border-radius: 10px; padding: 8px 12px; background: #0B2D6B; color: #fff; text-decoration: none; font-size: 13px; font-weight: 700; }
        .sn-fr-note { font-size: 12px; color: #64748b; }
        @media (max-width: 720px) { .sn-fr-grid { grid-template-columns: 1fr; } }
    </style>

    <div class="sn-fr">
        @if ($this->principal)
            @php($recon = $this->principalData())
            <div class="sn-fr-hero">
                <h2>Outstanding Company Fund</h2>
                <p>{{ $recon['center_name'] ?? 'Select a center' }} · As of {{ $recon['as_of'] ?? '' }}</p>
            </div>
            <a class="sn-fr-card is-fund">
                <span>Outstanding Company Fund</span>
                <strong>{{ $this->inr($recon['outstanding_company_fund'] ?? '0.00') }}</strong>
                <small>{{ $recon['formula'] ?? '' }}</small>
            </a>
            <div class="sn-fr-rows">
                <div class="row"><span>Verified Opening Principal</span><strong>{{ $this->inr($recon['opening_principal'] ?? '0.00') }}</strong></div>
                <div class="row"><span>Company Fund Credits</span><strong>{{ $this->inr($recon['company_fund_credits'] ?? '0.00') }}</strong></div>
                <div class="row"><span>Fund Returned</span><strong>{{ $this->inr($recon['fund_returned'] ?? '0.00') }}</strong></div>
            </div>
            @foreach (($recon['missing_records'] ?? []) as $note)
                <p class="sn-fr-note">{{ $note }}</p>
            @endforeach
            <a class="sn-fr-nav" href="{{ \App\Filament\Pages\FinancialReports::getUrl($query + ['tab' => 'budget']) }}">Back to Budget <span>›</span></a>
        @else
        <div class="sn-fr-hero">
            <h2>Financial Reports</h2>
            <p>{{ $summary['center_name'] ?? 'Select a center' }} · {{ $board['from'] ?? 'Start' }} to {{ $board['to'] ?? ($board['as_of'] ?? '') }}</p>
        </div>

        <div class="sn-fr-toolbar">
            <label>Center
                <select wire:model.live="centerId">
                    @if (! ($board['auto_selected'] ?? false))
                        <option value="">All Centers</option>
                    @endif
                    @foreach (($board['centers'] ?? []) as $center)
                        <option value="{{ $center['id'] }}">{{ $center['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>Reporting Period
                <select wire:model.live="period">
                    <option value="this_month">This Month</option>
                    <option value="last_month">Last Month</option>
                    <option value="financial_year">Financial Year</option>
                    <option value="all_time">All</option>
                    <option value="custom">Custom Date Range</option>
                </select>
            </label>
            @if ($period === 'custom')
                <label>From<input type="date" wire:model.live="from"></label>
                <label>To<input type="date" wire:model.live="to"></label>
            @endif
            <div class="sn-fr-actions">
                <a href="{{ route('admin.financial-reports.pdf', $query + ['report' => $tab]) }}" target="_blank">View PDF</a>
                <a href="{{ route('admin.financial-reports.pdf', $query + ['report' => $tab, 'download' => 1]) }}">Download PDF</a>
            </div>
        </div>

        <div class="sn-fr-tabs">
            <button type="button" wire:click="$set('tab', 'overview')" class="{{ $tab === 'overview' ? 'is-active' : '' }}">Overview</button>
            <button type="button" wire:click="$set('tab', 'budget')" class="{{ $tab === 'budget' ? 'is-active' : '' }}">Budget</button>
            <button type="button" wire:click="$set('tab', 'interest')" class="{{ $tab === 'interest' ? 'is-active' : '' }}">Interest</button>
        </div>

        @if ($tab === 'overview')
            <div class="sn-fr-grid">
                <a class="sn-fr-card is-income" href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl(['section' => 'income', 'center_id' => $this->centerId]) }}">
                    <span>Total Income</span>
                    <strong>{{ $this->inr($summary['total_income'] ?? '0.00') }}</strong>
                </a>
                <a class="sn-fr-card is-expense" href="{{ \App\Filament\Pages\ExpenseFinancialReports::getUrl($query + ['ledger' => 1]) }}">
                    <span>Total Expenses</span>
                    <strong>{{ $this->inr($summary['total_expenses'] ?? '0.00') }}</strong>
                    <small>Including accrued interest</small>
                </a>
                <div class="sn-fr-card sn-fr-wide {{ $loss ? 'is-loss' : 'is-profit' }}">
                    <span>Net Profit / Loss</span>
                    <strong>{{ $this->inr($net) }}</strong>
                    <small>Including accrued interest</small>
                </div>
                <a class="sn-fr-card sn-fr-wide" href="{{ \App\Filament\Pages\ExpenseFinancialReports::getUrl($query + ['paid' => 1]) }}">
                    <span>Total Paid Expenses</span>
                    <strong>{{ $this->inr($summary['total_paid_expenses'] ?? '0.00') }}</strong>
                </a>
            </div>
        @elseif ($tab === 'budget')
            <a class="sn-fr-card is-budget" href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl(['section' => 'ledger', 'center_id' => $this->centerId]) }}">
                <span>Available Budget</span>
                <strong>{{ $this->inr($summary['available_budget'] ?? '0.00') }}</strong>
                <small>{{ $board['balance_label'] ?? 'Current Balance' }}</small>
            </a>
            <div class="sn-fr-rows">
                <a href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl(['section' => 'credits', 'center_id' => $this->centerId]) }}"><span>Company Fund Received</span><strong>{{ $this->inr($summary['company_fund_received'] ?? '0.00') }}</strong></a>
                <a href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl(['section' => 'income', 'center_id' => $this->centerId]) }}"><span>Income Received</span><strong>{{ $this->inr($summary['income_received'] ?? '0.00') }}</strong></a>
                <a href="{{ \App\Filament\Pages\ExpenseFinancialReports::getUrl($query + ['paid' => 1]) }}"><span>Paid Expenses</span><strong>{{ $this->inr($summary['paid_expenses'] ?? '0.00') }}</strong></a>
                <a href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl(['section' => 'withdrawals', 'center_id' => $this->centerId]) }}"><span>Fund Returned</span><strong>{{ $this->inr($summary['fund_returned'] ?? '0.00') }}</strong></a>
            </div>
            <a class="sn-fr-card is-fund" href="{{ \App\Filament\Pages\FinancialReports::getUrl($query + ['principal' => 1]) }}">
                <span>Outstanding Company Fund</span>
                <strong>{{ $this->inr($summary['outstanding_company_fund'] ?? '0.00') }}</strong>
                <small>{{ $board['balance_label'] ?? 'Current Balance' }}</small>
            </a>
            <a class="sn-fr-nav" href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl(['section' => 'ledger', 'center_id' => $this->centerId]) }}">Budget Ledger <span>›</span></a>
            @if (empty($summary['activated']))
                <p class="sn-fr-note">Opening company fund balances are unverified. Outstanding Company Fund uses posted fund credits and verified opening principal only.</p>
            @endif
        @else
            <a class="sn-fr-card is-interest" href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl(['section' => 'overview', 'popup' => 'interest', 'center_id' => $this->centerId]) }}">
                <span>Total Accrued Interest</span>
                <strong>{{ $this->inr($summary['total_accrued_interest'] ?? '0.00') }}</strong>
            </a>
            <div class="sn-fr-rows">
                <a href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl(['section' => 'overview', 'popup' => 'balance', 'center_id' => $this->centerId]) }}"><span>Outstanding Company Fund</span><strong>{{ $this->inr($summary['outstanding_company_fund'] ?? '0.00') }}</strong></a>
                <a href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl(['section' => 'overview', 'popup' => 'interest', 'center_id' => $this->centerId]) }}"><span>Monthly Interest</span><strong>{{ $this->inr($summary['monthly_interest'] ?? '0.00') }}</strong></a>
            </div>
            <a class="sn-fr-nav" href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl(['section' => 'overview', 'popup' => 'interest', 'center_id' => $this->centerId]) }}">Interest Statement <span>›</span></a>
        @endif
        @endif
    </div>
</x-filament-panels::page>
