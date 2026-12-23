@php
    $inr = fn ($amount) => \App\Filament\Support\SalaryFormFields::inr($amount);
@endphp
<nav class="sn-payroll-nav sn-payroll-nav--monitor" aria-label="Payroll monitoring">
    <section class="sn-payroll-group">
        <p class="sn-payroll-group-label">Monitoring</p>
        <div class="sn-payroll-links" role="group">
            @foreach($this->sections() as $item)
                <button
                    type="button"
                    wire:click="open('{{ $item['id'] }}')"
                    class="sn-payroll-link {{ $section === $item['id'] ? 'is-active' : '' }}"
                    @if($section === $item['id']) aria-current="page" @endif
                >
                    {{ $item['label'] }}
                </button>
            @endforeach
        </div>
    </section>
</nav>

<div class="sn-payroll-body">
    @if($notice)
        <div class="sn-payroll-alert is-success" role="status">{{ $notice }}</div>
    @endif
    @if($error)
        <div class="sn-payroll-alert is-error" role="alert">{{ $error }}</div>
    @endif
    <p class="sn-payroll-note">Admin payroll is a read-only monitoring and reporting view. Salary generation, approval, and payment stay with the authorized operational roles.</p>

    <div class="sn-payroll-filters">
        <label class="sn-payroll-field">Project
            <select wire:model.live="projectId" class="sn-payroll-control">
                <option value="">All projects</option>
                @foreach($this->projects() as $project)
                    <option value="{{ $project->id }}">{{ $project->name }}</option>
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
            <select wire:model.live="employeeId" class="sn-payroll-control">
                <option value="">All employees</option>
                @foreach($this->employees() as $employee)
                    <option value="{{ $employee->id }}">{{ $employee->full_name }}</option>
                @endforeach
            </select>
        </label>
        <label class="sn-payroll-field">Month
            <select wire:model.live="month" class="sn-payroll-control">
                @if($section === 'ledger')
                    <option value="0">All months</option>
                @endif
                @foreach(range(1, 12) as $monthOption)
                    <option value="{{ $monthOption }}">{{ \Illuminate\Support\Carbon::create()->month($monthOption)->format('F') }}</option>
                @endforeach
            </select>
        </label>
        <label class="sn-payroll-field">Year
            <input type="number" wire:model.live="year" class="sn-payroll-control">
        </label>
        <label class="sn-payroll-field">Payroll status
            <select wire:model.live="payrollStatus" class="sn-payroll-control">
                <option value="">All statuses</option>
                <option value="attendance_pending">Attendance verification pending</option>
                <option value="attendance_verified">Attendance verified</option>
                <option value="salary_calculated">Pending center manager verification</option>
                <option value="pending_coordinator">Pending coordinator approval</option>
                <option value="pending_director">Pending director approval</option>
                <option value="approved_pending_payment">Approved – pending payment</option>
                <option value="partially_paid">Partially paid</option>
                <option value="paid">Paid</option>
                <option value="returned">Returned for correction</option>
            </select>
        </label>
        @if($section === 'history' || $section === 'slips')
            <label class="sn-payroll-field">Payment status
                <select wire:model.live="historyPaymentStatus" class="sn-payroll-control">
                    <option value="paid">Paid</option>
                    <option value="partial">Partially paid</option>
                    <option value="unpaid">Unpaid</option>
                    <option value="all">All payment statuses</option>
                </select>
            </label>
        @endif
        @if($section === 'ledger')
            <label class="sn-payroll-field">Financial year
                <select wire:model.live="financialYear" class="sn-payroll-control">
                    @foreach(range(((int) $year) - 2, ((int) $year) + 1) as $fy)
                        <option value="{{ $fy }}">FY {{ $fy }}-{{ substr((string) ($fy + 1), -2) }}</option>
                    @endforeach
                </select>
            </label>
        @endif
    </div>

    @if($section === 'dashboard')
        @php($summary = $this->summary())
        <div class="sn-payroll-kpis sn-payroll-kpis--monitor">
            <div class="sn-payroll-kpi is-navy">
                <p class="sn-payroll-kpi-label">Total Salaried Employees</p>
                <p class="sn-payroll-kpi-value">{{ $summary['total_salaried_employees'] ?? 0 }}</p>
            </div>
            <div class="sn-payroll-kpi is-royal">
                <p class="sn-payroll-kpi-label">Total Net Salary</p>
                <p class="sn-payroll-kpi-value">{{ $summary['total_net_salary_inr'] ?? '₹0.00' }}</p>
            </div>
            <div class="sn-payroll-kpi is-teal">
                <p class="sn-payroll-kpi-label">Total Salary Paid</p>
                <p class="sn-payroll-kpi-value">{{ $summary['total_salary_paid_inr'] ?? '₹0.00' }}</p>
            </div>
            <div class="sn-payroll-kpi is-amber">
                <p class="sn-payroll-kpi-label">Pending Salary Amount</p>
                <p class="sn-payroll-kpi-value">{{ $summary['pending_salary_amount_inr'] ?? '₹0.00' }}</p>
            </div>
            <div class="sn-payroll-kpi is-navy">
                <p class="sn-payroll-kpi-label">Employees Paid / Total Employees</p>
                <p class="sn-payroll-kpi-value">{{ $summary['employees_paid_label'] ?? '0 / 0' }}</p>
            </div>
            <div class="sn-payroll-kpi is-rose">
                <p class="sn-payroll-kpi-label">Outstanding Salary Advances</p>
                <p class="sn-payroll-kpi-value">{{ $summary['outstanding_salary_advances_inr'] ?? '₹0.00' }}</p>
            </div>
        </div>
        <div class="sn-payroll-actions sn-payroll-actions--toolbar">
            <button type="button" wire:click="open('history')" class="sn-payroll-btn is-primary">Salary History</button>
            <button type="button" wire:click="open('slips')" class="sn-payroll-btn is-secondary">Salary Slips</button>
            <button type="button" wire:click="open('ledger')" class="sn-payroll-btn is-secondary">Employee Salary Ledger</button>
            <a class="sn-payroll-btn is-secondary" href="{{ \App\Filament\Pages\PayrollReports::getUrl() }}">Payroll Reports</a>
        </div>
    @endif

    @if($section === 'history' || $section === 'slips')
        @php($rows = $section === 'slips' ? $this->slipRows() : $this->historyRows())
        <section class="sn-payroll-card">
            <h2 class="sn-payroll-card-title">{{ $section === 'slips' ? 'Salary Slips' : 'Salary History' }}</h2>
            <p class="sn-payroll-card-desc">
                {{ $section === 'slips'
                    ? 'Finalized payroll slips can be viewed, printed, and downloaded. Amounts come from the stored payroll snapshot.'
                    : 'Center-wise and employee-wise salary history. The default view shows paid salary records.' }}
            </p>
            <div class="sn-sheet-scroll">
                <table class="sn-sheet">
                    <thead>
                        <tr>
                            <th>Employee Name</th>
                            <th>Center</th>
                            <th>Salary Month</th>
                            <th class="sn-num">Gross Salary</th>
                            <th class="sn-num">Total Deductions</th>
                            <th class="sn-num">Net Salary</th>
                            <th class="sn-num">Paid Amount</th>
                            <th class="sn-num">Pending Balance</th>
                            <th>Payment Status</th>
                            <th>Payment Date</th>
                            <th>UTR / Transaction Reference</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr>
                                <td class="sn-name">{{ $row['employee_name'] }}</td>
                                <td>{{ $row['center'] }}</td>
                                <td>{{ $row['salary_month'] }}</td>
                                <td class="sn-num">{{ $row['gross_salary_inr'] }}</td>
                                <td class="sn-num">{{ $row['total_deductions_inr'] }}</td>
                                <td class="sn-num">{{ $row['net_salary_inr'] }}</td>
                                <td class="sn-num">{{ $row['paid_amount_inr'] }}</td>
                                <td class="sn-num">{{ $row['pending_balance_inr'] }}</td>
                                <td><span class="sn-status sn-status--{{ $row['payment_status'] }}">{{ $row['payment_status_label'] }}</span></td>
                                <td>{{ $row['payment_date'] }}</td>
                                <td>{{ $row['utr'] }}</td>
                                <td class="sn-actions">
                                    <button type="button" wire:click="showLine({{ $row['id'] }})" class="sn-payroll-btn is-secondary is-sm">View Details</button>
                                    <a class="sn-sheet-action" href="{{ route('admin.payroll.slip.view', $row['id']) }}" target="_blank">View Slip</a>
                                    <a class="sn-sheet-action" href="{{ route('admin.payroll.slip.view', $row['id']) }}?print=1" target="_blank">Print</a>
                                    <a class="sn-sheet-action" href="{{ route('admin.payroll.slip.pdf', $row['id']) }}">Download Salary Slip</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="12">No salary records match the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @if($this->detailLine())
            @php($detail = $this->detailLine())
            <section class="sn-payroll-card">
                <h2 class="sn-payroll-card-title">Salary details · {{ $detail->employee_name }}</h2>
                <p>Center {{ $detail->run?->center?->name }} · {{ $detail->run?->month }}/{{ $detail->run?->year }} · {{ $detail->run?->statusLabel() }}</p>
                <p>Gross {{ $inr($detail->monthly_gross) }} · Attendance deduction {{ $inr($detail->attendance_deduction) }} · Advance recovery {{ $inr($detail->advance_recovery) }} · Net {{ $inr($detail->net_payable) }}</p>
                <p>Paid {{ $inr($detail->paid_amount) }} · Status {{ $detail->payment_status }} · Payable days {{ $detail->snapshot['payable_days'] ?? '—' }}</p>
            </section>
        @endif
    @endif

    @if($section === 'ledger')
        @php($ledger = $this->ledgerData())
        <section class="sn-payroll-card">
            <h2 class="sn-payroll-card-title">Employee Salary Ledger</h2>
            <p class="sn-payroll-card-desc">Uses stored payroll and payment records. Advance recovery is shown once and is not deducted again from the running balance.</p>
            @if(! $this->employeeId)
                <p>Select an employee to open the salary ledger.</p>
            @else
                <p>Opening balance {{ $inr($ledger['opening']) }} · Closing balance {{ $inr($ledger['closing']) }}</p>
                <div class="sn-payroll-actions sn-payroll-actions--toolbar">
                    <a class="sn-payroll-btn is-secondary is-sm" href="{{ $this->ledgerExportUrl('pdf') }}">PDF</a>
                    <a class="sn-payroll-btn is-secondary is-sm" href="{{ $this->ledgerExportUrl('xlsx') }}">Excel</a>
                </div>
                <div class="sn-sheet-scroll">
                    <table class="sn-sheet">
                        <thead>
                            <tr>
                                <th class="sn-num">Opening Balance</th>
                                <th>Salary Month</th>
                                <th class="sn-num">Gross Salary</th>
                                <th class="sn-num">Attendance Deductions</th>
                                <th class="sn-num">Fixed Deductions</th>
                                <th class="sn-num">Salary Advance Recovery</th>
                                <th class="sn-num">Net Salary</th>
                                <th class="sn-num">Paid Amount</th>
                                <th class="sn-num">Outstanding Balance</th>
                                <th>Payment Date</th>
                                <th>UTR / Transaction Reference</th>
                                <th class="sn-num">Closing Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($ledger['rows'] as $row)
                                <tr>
                                    <td class="sn-num">{{ $inr($row['opening_balance']) }}</td>
                                    <td>{{ $row['salary_month'] }}</td>
                                    <td class="sn-num">{{ $inr($row['gross_salary']) }}</td>
                                    <td class="sn-num">{{ $inr($row['attendance_deductions']) }}</td>
                                    <td class="sn-num">{{ $inr($row['fixed_deductions']) }}</td>
                                    <td class="sn-num">{{ $inr($row['advance_recovery']) }}</td>
                                    <td class="sn-num">{{ $inr($row['net_salary']) }}</td>
                                    <td class="sn-num">{{ $inr($row['paid_amount']) }}</td>
                                    <td class="sn-num">{{ $inr($row['outstanding_balance']) }}</td>
                                    <td>{{ $row['payment_date'] }}</td>
                                    <td>{{ $row['utr'] }}</td>
                                    <td class="sn-num">{{ $inr($row['closing_balance']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="12">No finalized salary records for this employee in the selected period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
</div>
