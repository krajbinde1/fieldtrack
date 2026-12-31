@include('filament.partials.center-budget-page-styles')
@php($data = $this->summary())
<div>
    <div class="ft-budget-toolbar">
        <strong>Center Budget</strong>
        @if (! empty($data['url']))
            <a href="{{ $data['url'] }}" class="ft-budget-button is-secondary">Open Center Budget</a>
        @endif
    </div>
    <div class="ft-budget-grid">
        <div class="ft-budget-card is-primary"><span>Available Budget</span><strong>₹{{ $data['available_budget'] ?? '0.00' }}</strong></div>
        <div class="ft-budget-card"><span>Company Fund Credited</span><strong>₹{{ $data['total_company_fund_credited'] ?? '0.00' }}</strong></div>
        <div class="ft-budget-card"><span>Income Received</span><strong>₹{{ $data['total_income_received'] ?? '0.00' }}</strong></div>
        <div class="ft-budget-card"><span>Paid Expenses</span><strong>₹{{ $data['total_paid_expenses'] ?? '0.00' }}</strong></div>
        <div class="ft-budget-card"><span>Reserved Budget</span><strong>₹{{ $data['reserved_budget'] ?? '0.00' }}</strong></div>
        <div class="ft-budget-card"><span>Withdrawal to Company</span><strong>₹{{ $data['total_withdrawal_to_company'] ?? '0.00' }}</strong></div>
        <div class="ft-budget-card"><span>Outstanding Company Fund</span><strong>₹{{ $data['outstanding_company_principal'] ?? '0.00' }}</strong></div>
        <div class="ft-budget-card"><span>Current Monthly Interest</span><strong>₹{{ $data['current_monthly_interest'] ?? '0.00' }}</strong></div>
        <div class="ft-budget-card"><span>Total Accrued Interest</span><strong>₹{{ $data['total_accrued_interest'] ?? '0.00' }}</strong></div>
        <div class="ft-budget-card"><span>Pending Fund Requests</span><strong>{{ $data['pending_fund_raise_requests'] ?? 0 }}</strong></div>
    </div>
</div>
