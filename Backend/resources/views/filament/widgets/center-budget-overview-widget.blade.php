@include('filament.partials.center-budget-page-styles')
@php($data = $this->summary())
<div>
    <div class="ft-budget-toolbar">
        <strong>Center Budget</strong>
        @if (! empty($data['url']))
            <a href="{{ $data['url'] }}" class="ft-budget-button is-secondary">Open Center Budget</a>
        @endif
    </div>
    <div class="ft-budget-hero">
        <div class="ft-budget-card is-available"><span>Available Budget</span><strong>₹{{ $data['actual_available_budget'] ?? $data['available_budget'] ?? '0.00' }}</strong></div>
        <div class="ft-budget-card is-principal"><span>Balance Outstanding</span><strong>₹{{ $data['balance_outstanding'] ?? $data['outstanding_company_principal'] ?? '0.00' }}</strong></div>
    </div>
</div>
