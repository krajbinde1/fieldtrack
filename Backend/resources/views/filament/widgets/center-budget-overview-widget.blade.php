@include('filament.partials.center-budget-page-styles')
@php($data = $this->summary())
@php($available = $data['actual_available_budget'] ?? $data['available_budget'] ?? '0.00')
@php($availableNegative = \App\Support\Money::compare($available, '0.00') < 0)
<div>
    <div class="ft-budget-toolbar">
        <strong>Financial Reports</strong>
        @if (! empty($data['url']))
            <a href="{{ $data['url'] }}" class="ft-budget-button is-secondary">Open Financial Reports</a>
        @endif
    </div>
    <div class="ft-budget-hero">
        <div class="ft-budget-card is-available {{ $availableNegative ? 'is-negative' : '' }}"><span>Available Budget</span><strong>{{ \App\Support\Money::inrIndian($available) }}</strong></div>
        <div class="ft-budget-card is-principal"><span>Balance Outstanding</span><strong>{{ \App\Support\Money::inrIndian($data['balance_outstanding'] ?? $data['outstanding_company_principal'] ?? '0.00') }}</strong></div>
    </div>
</div>
