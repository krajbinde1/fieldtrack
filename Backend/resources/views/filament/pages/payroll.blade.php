<x-filament-panels::page>
    @if($this->isAdminMonitor())
        @include('filament.pages.partials.admin-payroll-monitor')
    @else
    @php
        $payrollGroups = [
            'Payroll' => ['dashboard', 'generate', 'corrections', 'advances', 'tracking', 'approvals', 'history', 'reports'],
            'Payments' => ['bank', 'payments', 'bulk', 'reopen', 'reversals'],
        ];
        $payrollSections = collect($this->sections())->keyBy('id');
        $groupedIds = collect($payrollGroups)->flatten();
        $remaining = $payrollSections->except($groupedIds->all());
        if ($remaining->isNotEmpty()) {
            $payrollGroups['More'] = $remaining->keys()->all();
        }
    @endphp
    <nav class="sn-payroll-nav" aria-label="Payroll sections">
        @foreach($payrollGroups as $group => $ids)
            @php($items = collect($ids)->map(fn ($id) => $payrollSections->get($id))->filter())
            @if($items->isNotEmpty())
                <section class="sn-payroll-group">
                    <p class="sn-payroll-group-label" id="payroll-group-{{ \Illuminate\Support\Str::slug($group) }}">{{ $group }}</p>
                    <div class="sn-payroll-links" role="group" aria-labelledby="payroll-group-{{ \Illuminate\Support\Str::slug($group) }}">
                        @foreach($items as $item)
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
            @endif
        @endforeach
    </nav>

    <div class="sn-payroll-body">
        @if($notice)
            <div class="sn-payroll-alert is-success" role="status">{{ $notice }}</div>
        @endif
        @if($error)
            <div class="sn-payroll-alert is-error" role="alert">{{ $error }}</div>
        @endif
        <p class="sn-payroll-note">{{ $this->statutoryNote() }}</p>

        <div class="sn-payroll-filters">
            <label class="sn-payroll-field">Center
                <select wire:model.live="centerId" class="sn-payroll-control">
                    <option value="">Select</option>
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
            <label class="sn-payroll-field">Month
                <input type="number" min="1" max="12" wire:model.live="month" class="sn-payroll-control">
            </label>
            <label class="sn-payroll-field">Year
                <input type="number" wire:model.live="year" class="sn-payroll-control">
            </label>
            <label class="sn-payroll-field">Employees
                <select wire:model.live="employeeScope" class="sn-payroll-control">
                    <option value="active">Active employees</option>
                    <option value="former">Former employees</option>
                    <option value="all">All employees</option>
                </select>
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
        </div>

        @if($section === 'dashboard')
            @php($summary = $this->summary())
            <div class="sn-payroll-module-grid">
                @foreach($this->sections() as $item)
                    @continue($item['id'] === 'dashboard')
                    <button type="button" wire:click="open('{{ $item['id'] }}')" class="sn-payroll-module-card">
                        <span>{{ $item['label'] }}</span>
                    </button>
                @endforeach
            </div>
            <div class="sn-payroll-kpis">
                @foreach(['total_employees' => 'Employees', 'configured_salary_employees' => 'Configured', 'missing_salary_configuration' => 'Missing salary', 'total_net_payable' => 'Net payable', 'pending_attendance_corrections' => 'Pending corrections', 'pending_payroll_approvals' => 'Pending approvals', 'pending_salary_payments' => 'Pending payments', 'outstanding_salary_advances' => 'Outstanding advances'] as $key => $label)
                    <div class="sn-payroll-kpi">
                        <p class="sn-payroll-kpi-label">{{ $label }}</p>
                        <p class="sn-payroll-kpi-value">{{ $summary[$key] ?? 0 }}</p>
                    </div>
                @endforeach
            </div>
        @endif

        @if($section === 'settings')
            <p class="sn-payroll-card-desc">Legal employer details are printed on salary slips. They stay separate from {{ config('brand.product_name') }}. Only an admin or director can save them.</p>
            <div class="sn-payroll-cards">
                <section class="sn-payroll-card">
                    <h2 class="sn-payroll-card-title">Legal Employer Details</h2>
                    <div class="sn-payroll-form-grid">
                        <label class="sn-payroll-field">Legal employer name
                            <input wire:model="employerName" class="sn-payroll-control">
                        </label>
                        <label class="sn-payroll-field">Contact
                            <input wire:model="employerContact" class="sn-payroll-control">
                        </label>
                        <label class="sn-payroll-field is-block">Address
                            <textarea wire:model="employerAddress" class="sn-payroll-control"></textarea>
                        </label>
                        <label class="sn-payroll-field is-block">Registration details
                            <textarea wire:model="employerRegistration" class="sn-payroll-control"></textarea>
                        </label>
                        <label class="sn-payroll-field is-block">Logo (JPG, PNG, or WEBP, max 2 MB)
                            <input type="file" wire:model="employerLogo" accept="image/jpeg,image/png,image/webp">
                        </label>
                    </div>
                </section>
                <section class="sn-payroll-card">
                    <h2 class="sn-payroll-card-title">Salary Structure</h2>
                    <div class="sn-payroll-form-grid">
                        <label class="sn-payroll-field">Structure
                            <select wire:model="structureMethod" class="sn-payroll-control">
                                <option value="simple">Simple Salary Structure</option>
                                <option value="professional">Professional Salary Structure</option>
                            </select>
                        </label>
                        <label class="sn-payroll-field">Effective month
                            <input type="date" wire:model="effectiveFrom" class="sn-payroll-control">
                        </label>
                    </div>
                </section>
                <section class="sn-payroll-card">
                    <h2 class="sn-payroll-card-title">Weekly Off Settings</h2>
                    <div class="sn-payroll-form-grid">
                        <label class="sn-payroll-field">Weekly off days (0=Sunday)
                            <input wire:model="weeklyOff" class="sn-payroll-control">
                        </label>
                    </div>
                </section>
                <section class="sn-payroll-card">
                    <h2 class="sn-payroll-card-title">Statutory Configuration</h2>
                    <div class="sn-payroll-form-grid">
                        <label class="sn-payroll-field">Statutory name
                            <input wire:model="statutoryName" class="sn-payroll-control">
                        </label>
                        <label class="sn-payroll-field">Employee amount
                            <input wire:model="statutoryEmployee" class="sn-payroll-control">
                        </label>
                        <label class="sn-payroll-field">Employer contribution
                            <input wire:model="statutoryEmployer" class="sn-payroll-control">
                        </label>
                    </div>
                </section>
            </div>
            <div class="sn-payroll-actions sn-payroll-actions--footer">
                <button type="button" wire:click="saveSettings" class="sn-payroll-btn is-primary">Save settings</button>
            </div>
            <ul class="sn-payroll-list">
                @foreach($this->settingHistory() as $setting)
                    <li class="sn-payroll-list-item">
                        <p>{{ $setting->effective_from->toDateString() }} · {{ $setting->structure_method }} · {{ $setting->employer_name }}</p>
                        @if($setting->employer_address)<p>{{ $setting->employer_address }}</p>@endif
                        @if($setting->employer_contact)<p>{{ $setting->employer_contact }}</p>@endif
                        @if($setting->employer_registration)<p>{{ $setting->employer_registration }}</p>@endif
                        @if($setting->logo_path)
                            <img src="{{ route('admin.payroll.logo', $setting) }}" alt="Employer logo">
                        @endif
                        <p class="is-muted">Salary slip preview uses this legal employer. Approved payroll keeps the snapshot from the time it was generated.</p>
                    </li>
                @endforeach
            </ul>
        @endif

        @if($section === 'salary')
            <section class="sn-payroll-card">
                <h2 class="sn-payroll-card-title">Employee Salary</h2>
                <div class="sn-payroll-form-grid">
                    <label class="sn-payroll-field">Monthly gross
                        <input wire:model="monthlyGross" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Effective date
                        <input type="date" wire:model="salaryEffective" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Basic
                        <input wire:model="basic" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">HRA
                        <input wire:model="hra" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Special allowance
                        <input wire:model="specialAllowance" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Conveyance
                        <input wire:model="conveyance" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Other allowances
                        <input wire:model="otherAllowances" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Revision reason
                        <input wire:model="revisionReason" class="sn-payroll-control">
                    </label>
                </div>
                <div class="sn-payroll-actions sn-payroll-actions--toolbar">
                    <button type="button" wire:click="saveSalary" class="sn-payroll-btn is-primary">Save salary</button>
                </div>
            </section>
        @endif

        @if($section === 'bank')
            <section class="sn-payroll-card">
                <h2 class="sn-payroll-card-title">Bank Details</h2>
                <div class="sn-payroll-form-grid">
                    <label class="sn-payroll-field">Account holder
                        <input wire:model="accountHolder" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Bank
                        <input wire:model="bankName" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Account number
                        <input wire:model="accountNumber" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Confirm account
                        <input wire:model="confirmAccountNumber" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">IFSC
                        <input wire:model="ifsc" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Branch
                        <input wire:model="branch" class="sn-payroll-control">
                    </label>
                </div>
                <div class="sn-payroll-actions sn-payroll-actions--toolbar">
                    <button type="button" wire:click="saveBank" class="sn-payroll-btn is-primary">Save bank details</button>
                </div>
            </section>
        @endif

        @if($section === 'holidays')
            <section class="sn-payroll-card">
                <h2 class="sn-payroll-card-title">Holiday Calendar</h2>
                <div class="sn-payroll-form-grid">
                    <label class="sn-payroll-field">Holiday
                        <input wire:model="holidayName" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Date
                        <input type="date" wire:model="holidayDate" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field is-check">
                        <input type="checkbox" wire:model="holidayPaid"> Paid holiday
                    </label>
                </div>
                <div class="sn-payroll-actions sn-payroll-actions--toolbar">
                    <button type="button" wire:click="saveHoliday" class="sn-payroll-btn is-primary">Save holiday</button>
                </div>
            </section>
            <ul class="sn-payroll-simple-list">
                @foreach($this->holidayRows() as $holiday)
                    <li>{{ $holiday->holiday_date->toDateString() }} · {{ $holiday->name }} · {{ $holiday->is_paid ? 'Paid' : 'Unpaid' }}</li>
                @endforeach
            </ul>
        @endif

        @if($section === 'corrections')
            <section class="sn-payroll-card">
                <h2 class="sn-payroll-card-title">Attendance Correction</h2>
                <div class="sn-payroll-form-grid">
                    <label class="sn-payroll-field">Employee
                        <select wire:model="correctionEmployeeId" class="sn-payroll-control" @disabled($this->employeeSelectDisabled())>
                            <option value="">{{ $this->employeeSelectPlaceholder() }}</option>
                            @if(! $this->employeeSelectDisabled() && $this->employees()->isNotEmpty())
                                @foreach($this->employees() as $employee)
                                    <option value="{{ $employee->id }}">{{ $employee->full_name }}</option>
                                @endforeach
                            @endif
                        </select>
                    </label>
                    <label class="sn-payroll-field">Date
                        <input type="date" wire:model="correctionDate" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Requested status
                        <select wire:model="correctionStatus" class="sn-payroll-control">
                            <option>Present</option><option>Half Day</option><option>Absent</option><option>Leave</option><option>Weekly Off</option>
                        </select>
                    </label>
                    <label class="sn-payroll-field">Punch in
                        <input wire:model="correctionIn" placeholder="09:00" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Punch out
                        <input wire:model="correctionOut" placeholder="18:00" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field is-block">Reason
                        <input wire:model="correctionReason" class="sn-payroll-control">
                    </label>
                </div>
                <div class="sn-payroll-actions sn-payroll-actions--toolbar">
                    <button type="button" wire:click="submitCorrection" class="sn-payroll-btn is-primary">Submit correction</button>
                </div>
            </section>
            @foreach($this->correctionRows() as $correction)
                <div class="sn-payroll-panel">
                    {{ $correction->employee?->full_name }} · {{ $correction->attendance_date->toDateString() }} · {{ $correction->original_status }} → {{ $correction->requested_status }} · {{ $correction->status }}
                    <div class="sn-payroll-actions">
                        <button type="button" wire:click="decideCorrection({{ $correction->id }}, 'approve')" class="sn-payroll-btn is-primary is-sm">Approve</button>
                        <button type="button" wire:click="decideCorrection({{ $correction->id }}, 'reject')" class="sn-payroll-btn is-danger is-sm">Reject</button>
                    </div>
                </div>
            @endforeach
        @endif

        @if($section === 'generate')
            @include('filament.pages.partials.monthly-payroll')
        @endif

        @if($section === 'approvals' || $section === 'history' || $section === 'tracking' || $section === 'payments' || $section === 'reports')
            @foreach($this->runs() as $payrollRun)
                <div class="sn-sheet-card">
                    <div class="sn-sheet-summary">
                        <span>{{ $payrollRun->center?->name }} · {{ $payrollRun->month }}/{{ $payrollRun->year }}</span>
                        <span class="sn-status">{{ $payrollRun->statusLabel() }}</span>
                        <span class="sn-sheet-total">Net {{ $payrollRun->totals['net_payable'] ?? '0.00' }}</span>
                    </div>
                    <p>Employer: {{ $payrollRun->settings_snapshot['employer_name'] ?? '' }} · {{ $payrollRun->structure_method }}</p>
                    <div class="sn-payroll-actions sn-payroll-actions--toolbar">
                        @if($section === 'generate')
                            <button type="button" wire:click="submitRun({{ $payrollRun->id }})" class="sn-payroll-btn is-primary is-sm">Submit</button>
                        @endif
                        @if($section === 'approvals')
                            <input wire:model="revisionReason" placeholder="Decision reason" class="sn-payroll-control sn-payroll-inline-input">
                            <button type="button" wire:click="decideRun({{ $payrollRun->id }}, 'approve')" class="sn-payroll-btn is-primary is-sm">Approve</button>
                            <button type="button" wire:click="decideRun({{ $payrollRun->id }}, 'return')" class="sn-payroll-btn is-warning is-sm">Return</button>
                            <button type="button" wire:click="decideRun({{ $payrollRun->id }}, 'reject')" class="sn-payroll-btn is-danger is-sm">Reject</button>
                        @endif
                        <a class="sn-payroll-btn is-secondary is-sm" href="{{ route('admin.payroll.sheet.pdf', $payrollRun) }}">PDF</a>
                        <a class="sn-payroll-btn is-secondary is-sm" href="{{ route('admin.payroll.sheet.xlsx', $payrollRun) }}">Excel</a>
                        @if(auth()->user()?->isFinanceTeam())
                            <a class="sn-payroll-btn is-secondary is-sm" href="{{ route('admin.payroll.bank.xlsx', $payrollRun) }}">Bank Excel</a>
                        @endif
                    </div>
                    <div class="sn-sheet-scroll">
                        <table class="sn-sheet">
                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th class="sn-num">Payable</th>
                                    <th class="sn-num">Deduction</th>
                                    <th class="sn-num">Net</th>
                                    <th>Payment</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($payrollRun->lines as $line)
                                    <tr>
                                        <td class="sn-name">{{ $line->employee_name }}</td>
                                        <td class="sn-num">{{ $line->snapshot['payable_days'] ?? '' }}</td>
                                        <td class="sn-num">{{ $line->attendance_deduction }}</td>
                                        <td class="sn-num">{{ $line->net_payable }}</td>
                                        <td class="sn-actions">
                                            <span class="sn-status">{{ $line->payment_status }}</span>
                                            <a class="sn-sheet-action" href="{{ route('admin.payroll.slip.pdf', $line) }}">Slip preview</a>
                                            @if($section === 'payments' && auth()->user()?->isFinanceTeam() && in_array($line->payment_status, ['unpaid', 'partial']))
                                                <button type="button" wire:click="payLine({{ $line->id }})" class="sn-payroll-btn is-primary is-sm">Record payment</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
            @if($section === 'payments')
                <section class="sn-payroll-card">
                    <h2 class="sn-payroll-card-title">Payment details</h2>
                    <div class="sn-payroll-form-grid is-3">
                        <label class="sn-payroll-field">Mode
                            <select wire:model="paymentMode" class="sn-payroll-control">
                                <option value="neft">NEFT</option><option value="rtgs">RTGS</option><option value="imps">IMPS</option><option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option><option value="other">Other</option>
                            </select>
                        </label>
                        <label class="sn-payroll-field">Reference
                            <input wire:model="paymentReference" class="sn-payroll-control">
                        </label>
                        <label class="sn-payroll-field">Date
                            <input type="date" wire:model="paymentDate" class="sn-payroll-control">
                        </label>
                    </div>
                </section>
            @endif
            @if($section === 'reports')
                <a class="sn-payroll-btn is-primary" href="{{ \App\Filament\Pages\PayrollReports::getUrl() }}">Open payroll reports</a>
            @endif
        @endif

        @if($section === 'bulk' && auth()->user()?->isFinanceTeam())
            @php($payableRun = $this->payableRun())
            <div class="sn-payroll-panel">
                <p class="sn-payroll-panel-title">Record a completed bank or cash payment. This does not send a transfer.</p>
                @if($payableRun)
                    <p>{{ $payableRun->center?->name }} · {{ $payableRun->month }}/{{ $payableRun->year }} · {{ str_replace('_', ' ', $payableRun->status) }}</p>
                    <div class="sn-payroll-actions">
                        <button type="button" wire:click="selectAllPayable" class="sn-payroll-btn is-secondary is-sm">Select all unpaid</button>
                        <button type="button" wire:click="clearPayableSelection" class="sn-payroll-btn is-secondary is-sm">Clear</button>
                        <a class="sn-payroll-btn is-secondary is-sm" href="{{ route('admin.payroll.bank.xlsx', $payableRun) }}">Bank Excel</a>
                        <span>Selected total ₹{{ $this->selectedAmount() }}</span>
                    </div>
                    <div class="sn-sheet-scroll">
                        <table class="sn-sheet">
                            <thead>
                                <tr>
                                    <th></th>
                                    <th>Employee</th>
                                    <th class="sn-num">Net</th>
                                    <th class="sn-num">Paid</th>
                                    <th class="sn-num">Outstanding</th>
                                    <th>Status</th>
                                    <th>Employee UTR</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($payableRun->lines as $line)
                                    @if(in_array($line->payment_status, ['unpaid', 'partial']))
                                        <tr>
                                            <td><input type="checkbox" value="{{ $line->id }}" wire:model.live="selectedLineIds" aria-label="Select {{ $line->employee_name }}"></td>
                                            <td class="sn-name">{{ $line->employee_name }}</td>
                                            <td class="sn-num">{{ $line->net_payable }}</td>
                                            <td class="sn-num">{{ $line->paid_amount }}</td>
                                            <td class="sn-num">{{ \App\Support\Money::sub($line->net_payable, $line->paid_amount) }}</td>
                                            <td><span class="sn-status">{{ $line->payment_status }}</span></td>
                                            <td><input wire:model="lineReferences.{{ $line->id }}" class="sn-payroll-control" placeholder="UTR" aria-label="Reference for {{ $line->employee_name }}"></td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="sn-payroll-form-grid is-3">
                        <label class="sn-payroll-field">Payment date
                            <input type="date" wire:model="paymentDate" class="sn-payroll-control">
                        </label>
                        <label class="sn-payroll-field">Payment mode
                            <select wire:model="paymentMode" class="sn-payroll-control">
                                <option value="neft">NEFT</option><option value="rtgs">RTGS</option><option value="imps">IMPS</option><option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option><option value="other">Other</option>
                            </select>
                        </label>
                        <label class="sn-payroll-field">Batch reference
                            <input wire:model="batchReference" class="sn-payroll-control">
                        </label>
                        <label class="sn-payroll-field is-block">Payment proof
                            <input type="file" wire:model="paymentProof">
                        </label>
                    </div>
                    <button type="button" wire:click="payBulkSelected" wire:confirm="Record these completed salary payments? This does not send a bank transfer." class="sn-payroll-btn is-primary">Record selected payments</button>
                @else
                    <p>Choose a center, month and year that has director-approved salary still waiting for payment.</p>
                @endif
            </div>
            <h2 class="sn-payroll-section-title">Batch payment history</h2>
            @foreach($this->paymentBatches() as $batch)
                <div class="sn-payroll-panel">
                    <p>{{ $batch->payment_date?->toDateString() }} · {{ $batch->payment_mode }} · {{ $batch->batch_reference }} · {{ $batch->payments->count() }} payments</p>
                    <ul class="sn-payroll-simple-list">
                        @foreach($batch->payments as $payment)
                            <li>{{ $payment->line?->employee_name ?? 'Employee' }} · ₹{{ $payment->amount }} · {{ $payment->reference_number }} · {{ $payment->kind }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        @endif

        @if($section === 'reopen' && auth()->user()?->isDirector())
            <div class="sn-payroll-panel">
                <p>Only approved payroll with no recorded payment can be reopened. Paid payroll stays locked. Use Financial Reversal for a recorded payment.</p>
                <label class="sn-payroll-field is-block">Reopening reason
                    <textarea wire:model="reopenReason" class="sn-payroll-control" rows="3"></textarea>
                </label>
            </div>
            @foreach($this->reopenableRuns() as $payrollRun)
                <div class="sn-payroll-panel">
                    {{ $payrollRun->center?->name }} · {{ $payrollRun->month }}/{{ $payrollRun->year }} · {{ str_replace('_', ' ', $payrollRun->status) }} · Net {{ $payrollRun->totals['net_payable'] ?? '0.00' }}
                    <div class="sn-payroll-actions">
                        <button type="button" wire:click="reopenRun({{ $payrollRun->id }})" wire:confirm="Reopen this approved payroll? It returns to draft and must be approved again." class="sn-payroll-btn is-warning is-sm">Reopen</button>
                    </div>
                </div>
            @endforeach
            <h2 class="sn-payroll-section-title">Reopening history</h2>
            @foreach($this->reopenHistory() as $log)
                <div class="sn-payroll-panel">
                    {{ $log->created_at }} · {{ $log->actor_role }} · {{ $log->reason }}
                    <p>Previous net {{ $log->previous_value['totals']['net_payable'] ?? '—' }} · {{ count($log->previous_value['lines'] ?? []) }} employee snapshot rows kept</p>
                </div>
            @endforeach
        @endif

        @if($section === 'reversals' && (auth()->user()?->isFinanceTeam() || auth()->user()?->isDirector()))
            <p class="sn-payroll-note">A reversal keeps the original payment. Finance requests it, the director authorizes it, and finance records it.</p>
            @if(auth()->user()?->isFinanceTeam())
                <section class="sn-payroll-card">
                    <h2 class="sn-payroll-card-title">Request reversal</h2>
                    <div class="sn-payroll-form-grid">
                        <label class="sn-payroll-field is-block">Original payment
                            <select wire:model="reversalPaymentId" class="sn-payroll-control">
                                <option value="">Select</option>
                                @foreach($this->reversiblePayments() as $payment)
                                    <option value="{{ $payment->id }}">{{ $payment->kind }} · {{ $payment->line?->employee_name ?? 'Advance' }} · ₹{{ $payment->amount }} · {{ $payment->payment_date?->toDateString() }} · {{ $payment->reference_number }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="sn-payroll-field is-block">Reason
                            <textarea wire:model="reversalReason" class="sn-payroll-control" rows="2"></textarea>
                        </label>
                        <label class="sn-payroll-field">Supporting evidence
                            <input type="file" wire:model="reversalEvidence">
                        </label>
                    </div>
                    <div class="sn-payroll-actions sn-payroll-actions--toolbar">
                        <button type="button" wire:click="requestReversal" class="sn-payroll-btn is-primary">Request reversal</button>
                    </div>
                </section>
            @endif
            @foreach($this->reversalRows() as $log)
                <div class="sn-payroll-panel">
                    <p>{{ $log->created_at }} · {{ str_replace('_', ' ', $log->action) }} · {{ $log->actor_role }}</p>
                    <p>Payment {{ $log->new_value['payment_id'] ?? '—' }} · ₹{{ $log->new_value['amount'] ?? ($log->previous_value['amount'] ?? '—') }} · {{ $log->previous_value['employee_name'] ?? '' }} · {{ $log->previous_value['reference'] ?? '' }}</p>
                    <p>{{ $log->reason }}</p>
                    <div class="sn-payroll-actions">
                        @if($log->action === 'reversal_requested' && auth()->user()?->isDirector() && ($log->new_value['authorized'] ?? false) !== true)
                            <button type="button" wire:click="authorizeReversal({{ $log->id }})" class="sn-payroll-btn is-primary is-sm">Authorize</button>
                        @endif
                        @if($log->action === 'reversal_authorized' && auth()->user()?->isFinanceTeam() && ($log->new_value['executed'] ?? false) !== true)
                            <button type="button" wire:click="executeReversal({{ $log->id }})" wire:confirm="Record this reversal? The original payment will stay in the history." class="sn-payroll-btn is-dark is-sm">Record reversal</button>
                        @endif
                    </div>
                </div>
            @endforeach
        @endif

        @if($section === 'advances')
            @foreach($this->advanceRows() as $advance)
                @php($ledger = $this->advanceLedgerSummary($advance))
                <div class="sn-payroll-panel">
                    <p>{{ $advance->employee?->full_name }} · requested {{ $advance->requested_amount }} · approved {{ $advance->approved_amount ?? '-' }} · {{ $advance->status }}</p>
                    <p>Payment status: {{ in_array($advance->status, ['advance_paid', 'recovery_in_progress', 'fully_recovered'], true) ? 'Paid' : 'Not paid' }} · Outstanding {{ $ledger['outstanding'] }} · Recovered {{ $ledger['recovered'] }} · Remaining recovery {{ $ledger['remaining'] }}</p>
                    <div class="sn-payroll-actions">
                        <button type="button" wire:click="decideAdvance({{ $advance->id }}, 'approve')" class="sn-payroll-btn is-primary is-sm">Approve</button>
                        <button type="button" wire:click="decideAdvance({{ $advance->id }}, 'reject')" class="sn-payroll-btn is-danger is-sm">Reject</button>
                        <button type="button" wire:click="payAdvance({{ $advance->id }})" class="sn-payroll-btn is-dark is-sm">Record payment</button>
                    </div>
                </div>
            @endforeach
        @endif

        @if($section === 'settlements')
            <section class="sn-payroll-card">
                <h2 class="sn-payroll-card-title">Final settlement</h2>
                <div class="sn-payroll-form-grid">
                    <label class="sn-payroll-field">Last working date
                        <input type="date" wire:model="settlementDate" class="sn-payroll-control">
                    </label>
                    <label class="sn-payroll-field">Exit reason
                        <input wire:model="settlementReason" class="sn-payroll-control">
                    </label>
                </div>
                <div class="sn-payroll-actions sn-payroll-actions--toolbar">
                    <button type="button" wire:click="startSettlement" class="sn-payroll-btn is-primary">Start settlement</button>
                </div>
            </section>
            @foreach($this->settlementRows() as $settlement)
                <div class="sn-payroll-panel">
                    {{ $settlement->employee?->full_name }} · net {{ $settlement->net_payable }} · {{ $settlement->status }}
                    <div class="sn-payroll-actions">
                        <button type="button" wire:click="decideSettlement({{ $settlement->id }}, 'approve')" class="sn-payroll-btn is-primary is-sm">Approve</button>
                        <button type="button" wire:click="decideSettlement({{ $settlement->id }}, 'reject')" class="sn-payroll-btn is-danger is-sm">Reject</button>
                        <button type="button" wire:click="paySettlement({{ $settlement->id }})" class="sn-payroll-btn is-dark is-sm">Record payment</button>
                    </div>
                </div>
            @endforeach
        @endif
    </div>
    @endif
</x-filament-panels::page>