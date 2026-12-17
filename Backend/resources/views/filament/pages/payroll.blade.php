<x-filament-panels::page>
    @php
        $payrollGroups = [
            'Overview' => ['dashboard', 'history', 'reports'],
            'Setup' => ['settings', 'salary', 'bank', 'holidays'],
            'Attendance' => ['corrections'],
            'Monthly payroll' => ['generate', 'approvals', 'payments', 'bulk', 'reopen'],
            'Adjustments' => ['reversals', 'advances', 'ledger', 'settlements'],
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

    @if($notice)
        <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $notice }}</div>
    @endif
    @if($error)
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
    @endif
    <p class="mb-4 text-sm text-gray-500">{{ $this->statutoryNote() }}</p>

    <div class="mb-4 grid gap-3 md:grid-cols-4">
        <label class="text-sm">Center
            <select wire:model.live="centerId" class="mt-1 w-full rounded-lg border-gray-300">
                <option value="">Select</option>
                @foreach($this->centers() as $center)
                    <option value="{{ $center->id }}">{{ $center->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">Employee
            <select wire:model.live="employeeId" class="mt-1 w-full rounded-lg border-gray-300">
                <option value="">Select</option>
                @foreach($this->employees() as $employee)
                    <option value="{{ $employee->id }}">{{ $employee->full_name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">Month <input type="number" min="1" max="12" wire:model.live="month" class="mt-1 w-full rounded-lg border-gray-300"></label>
        <label class="text-sm">Year <input type="number" wire:model.live="year" class="mt-1 w-full rounded-lg border-gray-300"></label>
    </div>

    @if($section === 'dashboard')
        @php($summary = $this->summary())
        <div class="grid gap-3 md:grid-cols-4">
            @foreach(['total_employees' => 'Employees', 'configured_salary_employees' => 'Configured', 'missing_salary_configuration' => 'Missing salary', 'total_net_payable' => 'Net payable', 'pending_attendance_corrections' => 'Pending corrections', 'pending_payroll_approvals' => 'Pending approvals', 'pending_salary_payments' => 'Pending payments', 'outstanding_salary_advances' => 'Outstanding advances'] as $key => $label)
                <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5">
                    <p class="text-sm text-gray-500">{{ $label }}</p>
                    <p class="mt-1 text-xl font-semibold">{{ $summary[$key] ?? 0 }}</p>
                </div>
            @endforeach
        </div>
    @endif

    @if($section === 'settings')
        <div class="grid gap-3 rounded-xl bg-white p-4 md:grid-cols-2">
            <p class="md:col-span-2 text-sm text-gray-600">Legal employer details are printed on salary slips. They stay separate from {{ config('brand.product_name') }}. Only an admin or director can save them.</p>
            <label class="text-sm">Legal employer name <input wire:model="employerName" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Address <textarea wire:model="employerAddress" class="mt-1 w-full rounded-lg border-gray-300"></textarea></label>
            <label class="text-sm">Contact <input wire:model="employerContact" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Registration details <textarea wire:model="employerRegistration" class="mt-1 w-full rounded-lg border-gray-300"></textarea></label>
            <label class="text-sm">Logo (JPG, PNG, or WEBP, max 2 MB) <input type="file" wire:model="employerLogo" accept="image/jpeg,image/png,image/webp" class="mt-1 w-full"></label>
            <label class="text-sm">Structure
                <select wire:model="structureMethod" class="mt-1 w-full rounded-lg border-gray-300">
                    <option value="simple">Simple Salary Structure</option>
                    <option value="professional">Professional Salary Structure</option>
                </select>
            </label>
            <label class="text-sm">Weekly off days (0=Sunday) <input wire:model="weeklyOff" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Effective month <input type="date" wire:model="effectiveFrom" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Statutory name <input wire:model="statutoryName" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Employee amount <input wire:model="statutoryEmployee" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Employer contribution <input wire:model="statutoryEmployer" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <button type="button" wire:click="saveSettings" class="rounded-lg bg-teal-700 px-4 py-2 text-white">Save settings</button>
        </div>
        <ul class="mt-4 space-y-3 text-sm">
            @foreach($this->settingHistory() as $setting)
                <li class="rounded-lg bg-white p-3 ring-1 ring-gray-200">
                    <p>{{ $setting->effective_from->toDateString() }} · {{ $setting->structure_method }} · {{ $setting->employer_name }}</p>
                    @if($setting->employer_address)<p>{{ $setting->employer_address }}</p>@endif
                    @if($setting->employer_contact)<p>{{ $setting->employer_contact }}</p>@endif
                    @if($setting->employer_registration)<p>{{ $setting->employer_registration }}</p>@endif
                    @if($setting->logo_path)
                        <img src="{{ route('admin.payroll.logo', $setting) }}" alt="Employer logo" class="mt-2 h-12">
                    @endif
                    <p class="mt-2 text-gray-500">Salary slip preview uses this legal employer. Approved payroll keeps the snapshot from the time it was generated.</p>
                </li>
            @endforeach
        </ul>
    @endif

    @if($section === 'salary')
        <div class="grid gap-3 rounded-xl bg-white p-4 md:grid-cols-2">
            <label class="text-sm">Monthly gross <input wire:model="monthlyGross" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Effective date <input type="date" wire:model="salaryEffective" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Basic <input wire:model="basic" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">HRA <input wire:model="hra" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Special allowance <input wire:model="specialAllowance" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Conveyance <input wire:model="conveyance" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Other allowances <input wire:model="otherAllowances" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Revision reason <input wire:model="revisionReason" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <button type="button" wire:click="saveSalary" class="rounded-lg bg-teal-700 px-4 py-2 text-white">Save salary</button>
        </div>
    @endif

    @if($section === 'bank')
        <div class="grid gap-3 rounded-xl bg-white p-4 md:grid-cols-2">
            <label class="text-sm">Account holder <input wire:model="accountHolder" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Bank <input wire:model="bankName" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Account number <input wire:model="accountNumber" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Confirm account <input wire:model="confirmAccountNumber" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">IFSC <input wire:model="ifsc" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Branch <input wire:model="branch" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <button type="button" wire:click="saveBank" class="rounded-lg bg-teal-700 px-4 py-2 text-white">Save bank details</button>
        </div>
    @endif

    @if($section === 'holidays')
        <div class="grid gap-3 rounded-xl bg-white p-4 md:grid-cols-2">
            <label class="text-sm">Holiday <input wire:model="holidayName" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Date <input type="date" wire:model="holidayDate" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm"><input type="checkbox" wire:model="holidayPaid"> Paid holiday</label>
            <button type="button" wire:click="saveHoliday" class="rounded-lg bg-teal-700 px-4 py-2 text-white">Save holiday</button>
        </div>
        <ul class="mt-4 text-sm">
            @foreach($this->holidayRows() as $holiday)
                <li>{{ $holiday->holiday_date->toDateString() }} · {{ $holiday->name }} · {{ $holiday->is_paid ? 'Paid' : 'Unpaid' }}</li>
            @endforeach
        </ul>
    @endif

    @if($section === 'corrections')
        <div class="grid gap-3 rounded-xl bg-white p-4 md:grid-cols-2">
            <label class="text-sm">Employee
                <select wire:model="correctionEmployeeId" class="mt-1 w-full rounded-lg border-gray-300">
                    <option value="">Select</option>
                    @foreach($this->employees() as $employee)
                        <option value="{{ $employee->id }}">{{ $employee->full_name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">Date <input type="date" wire:model="correctionDate" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Requested status
                <select wire:model="correctionStatus" class="mt-1 w-full rounded-lg border-gray-300">
                    <option>Present</option><option>Half Day</option><option>Absent</option><option>Leave</option><option>Weekly Off</option>
                </select>
            </label>
            <label class="text-sm">Punch in <input wire:model="correctionIn" placeholder="09:00" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Punch out <input wire:model="correctionOut" placeholder="18:00" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Reason <input wire:model="correctionReason" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <button type="button" wire:click="submitCorrection" class="rounded-lg bg-teal-700 px-4 py-2 text-white">Submit correction</button>
        </div>
        @foreach($this->correctionRows() as $correction)
            <div class="mt-3 rounded-xl bg-white p-3 text-sm">
                {{ $correction->employee?->full_name }} · {{ $correction->attendance_date->toDateString() }} · {{ $correction->original_status }} → {{ $correction->requested_status }} · {{ $correction->status }}
                <div class="mt-2 flex gap-2">
                    <button type="button" wire:click="decideCorrection({{ $correction->id }}, 'approve')" class="rounded bg-teal-700 px-3 py-1 text-white">Approve</button>
                    <button type="button" wire:click="decideCorrection({{ $correction->id }}, 'reject')" class="rounded bg-red-700 px-3 py-1 text-white">Reject</button>
                </div>
            </div>
        @endforeach
    @endif

    @if($section === 'generate' || $section === 'approvals' || $section === 'history' || $section === 'payments' || $section === 'reports')
        @if($section === 'generate')
            <button type="button" wire:click="generate" class="mb-4 rounded-lg bg-teal-700 px-4 py-2 text-white">Calculate draft payroll</button>
        @endif
        @foreach($this->runs() as $payrollRun)
            <div class="sn-sheet-card mb-4 text-sm">
                <div class="sn-sheet-summary">
                    <span>{{ $payrollRun->center?->name }} · {{ $payrollRun->month }}/{{ $payrollRun->year }}</span>
                    <span class="sn-status">{{ str_replace('_', ' ', $payrollRun->status) }}</span>
                    <span class="sn-sheet-total">Net {{ $payrollRun->totals['net_payable'] ?? '0.00' }}</span>
                </div>
                <p>Employer: {{ $payrollRun->settings_snapshot['employer_name'] ?? '' }} · {{ $payrollRun->structure_method }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @if($section === 'generate')
                        <button type="button" wire:click="submitRun({{ $payrollRun->id }})" class="rounded bg-teal-700 px-3 py-1 text-white">Submit</button>
                    @endif
                    @if($section === 'approvals')
                        <input wire:model="revisionReason" placeholder="Decision reason" class="rounded border-gray-300">
                        <button type="button" wire:click="decideRun({{ $payrollRun->id }}, 'approve')" class="rounded bg-teal-700 px-3 py-1 text-white">Approve</button>
                        <button type="button" wire:click="decideRun({{ $payrollRun->id }}, 'return')" class="rounded bg-amber-600 px-3 py-1 text-white">Return</button>
                        <button type="button" wire:click="decideRun({{ $payrollRun->id }}, 'reject')" class="rounded bg-red-700 px-3 py-1 text-white">Reject</button>
                    @endif
                    <a class="rounded bg-gray-100 px-3 py-1" href="{{ route('admin.payroll.sheet.pdf', $payrollRun) }}">PDF</a>
                    <a class="rounded bg-gray-100 px-3 py-1" href="{{ route('admin.payroll.sheet.xlsx', $payrollRun) }}">Excel</a>
                    @if(auth()->user()?->isFinanceTeam())
                        <a class="rounded bg-gray-100 px-3 py-1" href="{{ route('admin.payroll.bank.xlsx', $payrollRun) }}">Bank Excel</a>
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
                                            <button type="button" wire:click="payLine({{ $line->id }})" class="ml-2 rounded bg-teal-700 px-2 py-1 text-white">Record payment</button>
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
            <div class="grid gap-3 md:grid-cols-3">
                <label class="text-sm">Mode
                    <select wire:model="paymentMode" class="mt-1 w-full rounded-lg border-gray-300">
                        <option value="neft">NEFT</option><option value="rtgs">RTGS</option><option value="imps">IMPS</option><option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option><option value="other">Other</option>
                    </select>
                </label>
                <label class="text-sm">Reference <input wire:model="paymentReference" class="mt-1 w-full rounded-lg border-gray-300"></label>
                <label class="text-sm">Date <input type="date" wire:model="paymentDate" class="mt-1 w-full rounded-lg border-gray-300"></label>
            </div>
        @endif
        @if($section === 'reports')
            <a class="mt-4 inline-block rounded-lg bg-teal-700 px-4 py-2 text-white" href="{{ \App\Filament\Pages\PayrollReports::getUrl() }}">Open payroll reports</a>
        @endif
    @endif

    @if($section === 'bulk' && auth()->user()?->isFinanceTeam())
        @php($payableRun = $this->payableRun())
        <div class="mb-4 rounded-xl bg-white p-4 text-sm">
            <p class="font-semibold">Record a completed bank or cash payment. This does not send a transfer.</p>
            @if($payableRun)
                <p class="mt-2">{{ $payableRun->center?->name }} · {{ $payableRun->month }}/{{ $payableRun->year }} · {{ str_replace('_', ' ', $payableRun->status) }}</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" wire:click="selectAllPayable" class="rounded bg-gray-100 px-3 py-1">Select all unpaid</button>
                    <button type="button" wire:click="clearPayableSelection" class="rounded bg-gray-100 px-3 py-1">Clear</button>
                    <a class="rounded bg-gray-100 px-3 py-1" href="{{ route('admin.payroll.bank.xlsx', $payableRun) }}">Bank Excel</a>
                    <span class="self-center">Selected total ₹{{ $this->selectedAmount() }}</span>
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
                                        <td><input wire:model="lineReferences.{{ $line->id }}" class="w-full rounded border-gray-300" placeholder="UTR" aria-label="Reference for {{ $line->employee_name }}"></td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 grid gap-3 md:grid-cols-3">
                    <label class="text-sm">Payment date <input type="date" wire:model="paymentDate" class="mt-1 w-full rounded-lg border-gray-300"></label>
                    <label class="text-sm">Payment mode
                        <select wire:model="paymentMode" class="mt-1 w-full rounded-lg border-gray-300">
                            <option value="neft">NEFT</option><option value="rtgs">RTGS</option><option value="imps">IMPS</option><option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option><option value="other">Other</option>
                        </select>
                    </label>
                    <label class="text-sm">Batch reference <input wire:model="batchReference" class="mt-1 w-full rounded-lg border-gray-300"></label>
                    <label class="text-sm">Payment proof <input type="file" wire:model="paymentProof" class="mt-1 w-full"></label>
                </div>
                <button type="button" wire:click="payBulkSelected" wire:confirm="Record these completed salary payments? This does not send a bank transfer." class="mt-3 rounded bg-teal-700 px-4 py-2 text-white">Record selected payments</button>
            @else
                <p class="mt-2">Choose a center, month and year that has director-approved salary still waiting for payment.</p>
            @endif
        </div>
        <h2 class="mb-2 font-semibold">Batch payment history</h2>
        @foreach($this->paymentBatches() as $batch)
            <div class="mb-3 rounded-xl bg-white p-3 text-sm">
                <p>{{ $batch->payment_date?->toDateString() }} · {{ $batch->payment_mode }} · {{ $batch->batch_reference }} · {{ $batch->payments->count() }} payments</p>
                <ul class="mt-2">
                    @foreach($batch->payments as $payment)
                        <li>{{ $payment->line?->employee_name ?? 'Employee' }} · ₹{{ $payment->amount }} · {{ $payment->reference_number }} · {{ $payment->kind }}</li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    @endif

    @if($section === 'reopen' && auth()->user()?->isDirector())
        <div class="mb-4 rounded-xl bg-white p-4 text-sm">
            <p>Only approved payroll with no recorded payment can be reopened. Paid payroll stays locked. Use Financial Reversal for a recorded payment.</p>
            <label class="mt-3 block">Reopening reason
                <textarea wire:model="reopenReason" class="mt-1 w-full rounded-lg border-gray-300" rows="3"></textarea>
            </label>
        </div>
        @foreach($this->reopenableRuns() as $payrollRun)
            <div class="mb-3 rounded-xl bg-white p-3 text-sm">
                {{ $payrollRun->center?->name }} · {{ $payrollRun->month }}/{{ $payrollRun->year }} · {{ str_replace('_', ' ', $payrollRun->status) }} · Net {{ $payrollRun->totals['net_payable'] ?? '0.00' }}
                <button type="button" wire:click="reopenRun({{ $payrollRun->id }})" wire:confirm="Reopen this approved payroll? It returns to draft and must be approved again." class="ml-2 rounded bg-amber-600 px-3 py-1 text-white">Reopen</button>
            </div>
        @endforeach
        <h2 class="mb-2 mt-4 font-semibold">Reopening history</h2>
        @foreach($this->reopenHistory() as $log)
            <div class="mb-2 rounded-xl bg-white p-3 text-sm">
                {{ $log->created_at }} · {{ $log->actor_role }} · {{ $log->reason }}
                <p>Previous net {{ $log->previous_value['totals']['net_payable'] ?? '—' }} · {{ count($log->previous_value['lines'] ?? []) }} employee snapshot rows kept</p>
            </div>
        @endforeach
    @endif

    @if($section === 'reversals' && (auth()->user()?->isFinanceTeam() || auth()->user()?->isDirector()))
        <p class="mb-3 text-sm">A reversal keeps the original payment. Finance requests it, the director authorizes it, and finance records it.</p>
        @if(auth()->user()?->isFinanceTeam())
            <div class="mb-4 grid gap-3 rounded-xl bg-white p-4 md:grid-cols-2">
                <label class="text-sm">Original payment
                    <select wire:model="reversalPaymentId" class="mt-1 w-full rounded-lg border-gray-300">
                        <option value="">Select</option>
                        @foreach($this->reversiblePayments() as $payment)
                            <option value="{{ $payment->id }}">{{ $payment->kind }} · {{ $payment->line?->employee_name ?? 'Advance' }} · ₹{{ $payment->amount }} · {{ $payment->payment_date?->toDateString() }} · {{ $payment->reference_number }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm">Reason <textarea wire:model="reversalReason" class="mt-1 w-full rounded-lg border-gray-300" rows="2"></textarea></label>
                <label class="text-sm">Supporting evidence <input type="file" wire:model="reversalEvidence" class="mt-1 w-full"></label>
                <button type="button" wire:click="requestReversal" class="rounded-lg bg-teal-700 px-4 py-2 text-white">Request reversal</button>
            </div>
        @endif
        @foreach($this->reversalRows() as $log)
            <div class="mb-3 rounded-xl bg-white p-3 text-sm">
                <p>{{ $log->created_at }} · {{ str_replace('_', ' ', $log->action) }} · {{ $log->actor_role }}</p>
                <p>Payment {{ $log->new_value['payment_id'] ?? '—' }} · ₹{{ $log->new_value['amount'] ?? ($log->previous_value['amount'] ?? '—') }} · {{ $log->previous_value['employee_name'] ?? '' }} · {{ $log->previous_value['reference'] ?? '' }}</p>
                <p>{{ $log->reason }}</p>
                @if($log->action === 'reversal_requested' && auth()->user()?->isDirector() && ($log->new_value['authorized'] ?? false) !== true)
                    <button type="button" wire:click="authorizeReversal({{ $log->id }})" class="mt-2 rounded bg-teal-700 px-3 py-1 text-white">Authorize</button>
                @endif
                @if($log->action === 'reversal_authorized' && auth()->user()?->isFinanceTeam() && ($log->new_value['executed'] ?? false) !== true)
                    <button type="button" wire:click="executeReversal({{ $log->id }})" wire:confirm="Record this reversal? The original payment will stay in the history." class="mt-2 rounded bg-gray-800 px-3 py-1 text-white">Record reversal</button>
                @endif
            </div>
        @endforeach
    @endif

    @if($section === 'advances' || $section === 'ledger')
        @foreach($this->advanceRows() as $advance)
            <div class="mb-3 rounded-xl bg-white p-3 text-sm">
                {{ $advance->employee?->full_name }} · requested {{ $advance->requested_amount }} · approved {{ $advance->approved_amount ?? '-' }} · {{ $advance->status }}
                <div class="mt-2 flex gap-2">
                    <button type="button" wire:click="decideAdvance({{ $advance->id }}, 'approve')" class="rounded bg-teal-700 px-3 py-1 text-white">Approve</button>
                    <button type="button" wire:click="decideAdvance({{ $advance->id }}, 'reject')" class="rounded bg-red-700 px-3 py-1 text-white">Reject</button>
                    <button type="button" wire:click="payAdvance({{ $advance->id }})" class="rounded bg-gray-800 px-3 py-1 text-white">Record payment</button>
                </div>
            </div>
        @endforeach
    @endif

    @if($section === 'settlements')
        <div class="mb-4 grid gap-3 rounded-xl bg-white p-4 md:grid-cols-2">
            <label class="text-sm">Last working date <input type="date" wire:model="settlementDate" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <label class="text-sm">Exit reason <input wire:model="settlementReason" class="mt-1 w-full rounded-lg border-gray-300"></label>
            <button type="button" wire:click="startSettlement" class="rounded-lg bg-teal-700 px-4 py-2 text-white">Start settlement</button>
        </div>
        @foreach($this->settlementRows() as $settlement)
            <div class="mb-3 rounded-xl bg-white p-3 text-sm">
                {{ $settlement->employee?->full_name }} · net {{ $settlement->net_payable }} · {{ $settlement->status }}
                <div class="mt-2 flex gap-2">
                    <button type="button" wire:click="decideSettlement({{ $settlement->id }}, 'approve')" class="rounded bg-teal-700 px-3 py-1 text-white">Approve</button>
                    <button type="button" wire:click="decideSettlement({{ $settlement->id }}, 'reject')" class="rounded bg-red-700 px-3 py-1 text-white">Reject</button>
                    <button type="button" wire:click="paySettlement({{ $settlement->id }})" class="rounded bg-gray-800 px-3 py-1 text-white">Record payment</button>
                </div>
            </div>
        @endforeach
    @endif
</x-filament-panels::page>
