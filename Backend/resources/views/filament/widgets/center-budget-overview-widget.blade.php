@php($data = $this->summary())
<div class="fi-wi-widget space-y-2">
    <div class="flex items-center justify-between">
        <p class="text-sm font-semibold">Center Budget</p>
        @if (! empty($data['url']))
            <a href="{{ $data['url'] }}" class="text-sm text-primary-600">Open Center Budget</a>
        @endif
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;">
        <div class="rounded border p-2 bg-emerald-50"><p class="text-xs">Available Budget</p><p class="font-semibold">₹{{ $data['available_budget'] ?? '0.00' }}</p></div>
        <div class="rounded border p-2"><p class="text-xs">Company Fund Credited</p><p class="font-semibold">₹{{ $data['total_company_fund_credited'] ?? '0.00' }}</p></div>
        <div class="rounded border p-2"><p class="text-xs">Income Received</p><p class="font-semibold">₹{{ $data['total_income_received'] ?? '0.00' }}</p></div>
        <div class="rounded border p-2"><p class="text-xs">Paid Expenses</p><p class="font-semibold">₹{{ $data['total_paid_expenses'] ?? '0.00' }}</p></div>
        <div class="rounded border p-2"><p class="text-xs">Reserved Budget</p><p class="font-semibold">₹{{ $data['reserved_budget'] ?? '0.00' }}</p></div>
        <div class="rounded border p-2"><p class="text-xs">Withdrawal to Company</p><p class="font-semibold">₹{{ $data['total_withdrawal_to_company'] ?? '0.00' }}</p></div>
        <div class="rounded border p-2"><p class="text-xs">Outstanding Principal</p><p class="font-semibold">₹{{ $data['outstanding_company_principal'] ?? '0.00' }}</p></div>
        <div class="rounded border p-2"><p class="text-xs">Current Monthly Interest</p><p class="font-semibold">₹{{ $data['current_monthly_interest'] ?? '0.00' }}</p></div>
        <div class="rounded border p-2"><p class="text-xs">Accrued Interest</p><p class="font-semibold">₹{{ $data['total_accrued_interest'] ?? '0.00' }}</p></div>
        <div class="rounded border p-2"><p class="text-xs">Pending Fund Requests</p><p class="font-semibold">{{ $data['pending_fund_raise_requests'] ?? 0 }}</p></div>
    </div>
</div>
