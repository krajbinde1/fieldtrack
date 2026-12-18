<x-filament-panels::page>
    @php
        $payrollReport = $this->reportData();
        $numericHeaders = ['Gross', 'Earned', 'Deductions', 'Net', 'Amount', 'Payable', 'Payable days', 'Calendar days', 'Present', 'Absent', 'Leave', 'Paid', 'Outstanding', 'Payments'];
    @endphp
    <div class="sn-payroll-body">
        <div class="sn-payroll-filters is-wide">
            <label class="sn-payroll-field">Report
                <select wire:model.live="report" class="sn-payroll-control">
                    @foreach($this->reportTypes() as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="sn-payroll-field">Center
                <select wire:model.live="centerId" class="sn-payroll-control">
                    <option value="">All authorized centers</option>
                    @foreach($this->centers() as $center)
                        <option value="{{ $center->id }}">{{ $center->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="sn-payroll-field">Employee
                <select wire:model.live="employeeId" class="sn-payroll-control" @disabled($this->employeeSelectDisabled())>
                    <option value="">{{ $this->employeeSelectPlaceholder() }}</option>
                    @if(! $this->employeeSelectDisabled() && $this->employees()->isNotEmpty())
                        @foreach($this->employees() as $employee)
                            <option value="{{ $employee->id }}">{{ $employee->full_name }}</option>
                        @endforeach
                    @endif
                </select>
            </label>
            <label class="sn-payroll-field">Employees
                <select wire:model.live="employeeScope" class="sn-payroll-control">
                    <option value="all">All employees</option>
                    <option value="active">Active employees</option>
                    <option value="former">Former employees</option>
                </select>
            </label>
            <label class="sn-payroll-field">Status
                <input wire:model.live="status" placeholder="Status or payment mode" class="sn-payroll-control">
            </label>
            <label class="sn-payroll-field">Month
                <input type="number" min="1" max="12" wire:model.live="month" class="sn-payroll-control">
            </label>
            <label class="sn-payroll-field">Year
                <input type="number" wire:model.live="year" class="sn-payroll-control">
            </label>
            <label class="sn-payroll-field">From
                <input type="date" wire:model.live="dateFrom" class="sn-payroll-control">
            </label>
            <label class="sn-payroll-field">To
                <input type="date" wire:model.live="dateTo" class="sn-payroll-control">
            </label>
        </div>

        @if($error)
            <div class="sn-payroll-alert is-error" role="alert">{{ $error }}</div>
        @endif
        @if($payrollReport['note'] !== '')
            <div class="sn-payroll-alert is-warning" role="status">{{ $payrollReport['note'] }}</div>
        @endif

        <div class="sn-payroll-actions">
            <a class="sn-payroll-btn is-secondary" href="{{ $this->exportUrl('pdf') }}">PDF</a>
            <a class="sn-payroll-btn is-secondary" href="{{ $this->exportUrl('xlsx') }}">Excel</a>
        </div>

        <div class="sn-sheet-card">
            <div class="sn-sheet-scroll">
                <table class="sn-sheet">
                    <thead>
                        <tr>
                            @foreach($payrollReport['columns'] as $column)
                                <th class="{{ in_array($column, $numericHeaders, true) ? 'sn-num' : '' }}">{{ $column }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($payrollReport['rows'] as $row)
                            <tr>
                                @foreach(array_values($row) as $index => $cell)
                                    <td class="{{ in_array($payrollReport['columns'][$index] ?? '', $numericHeaders, true) ? 'sn-num' : 'sn-name' }}">{{ $cell }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ max(count($payrollReport['columns']), 1) }}">No rows for these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($payrollReport['totals'] !== [])
                <div class="sn-sheet-totals">
                    @foreach($payrollReport['totals'] as $label => $value)
                        <span>{{ $label }}: {{ $value }}</span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>