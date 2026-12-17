<x-filament-panels::page>
    <div class="mb-4 flex flex-wrap gap-2">
        @foreach($this->sections() as $item)
            <button type="button" wire:click="open('{{ $item['id'] }}')" class="rounded-lg px-3 py-2 text-sm {{ $section === $item['id'] ? 'bg-teal-700 text-white' : 'bg-white text-gray-700 ring-1 ring-gray-200' }}">
                {{ $item['label'] }}
            </button>
        @endforeach
    </div>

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
            <label class="text-sm">Employer name <input wire:model="employerName" class="mt-1 w-full rounded-lg border-gray-300"></label>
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
        <ul class="mt-4 text-sm">
            @foreach($this->settingHistory() as $setting)
                <li>{{ $setting->effective_from->toDateString() }} · {{ $setting->structure_method }} · {{ $setting->employer_name }}</li>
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
            <div class="mb-4 rounded-xl bg-white p-4 text-sm">
                <p class="font-semibold">{{ $payrollRun->center?->name }} · {{ $payrollRun->month }}/{{ $payrollRun->year }} · {{ str_replace('_', ' ', $payrollRun->status) }} · Net {{ $payrollRun->totals['net_payable'] ?? '0.00' }}</p>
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
                <table class="mt-3 w-full">
                    <tr><th>Employee</th><th>Payable</th><th>Deduction</th><th>Net</th><th>Payment</th></tr>
                    @foreach($payrollRun->lines as $line)
                        <tr>
                            <td>{{ $line->employee_name }}</td>
                            <td>{{ $line->snapshot['payable_days'] ?? '' }}</td>
                            <td>{{ $line->attendance_deduction }}</td>
                            <td>{{ $line->net_payable }}</td>
                            <td>{{ $line->payment_status }}
                                @if($section === 'payments' && in_array($line->payment_status, ['unpaid', 'partial']))
                                    <button type="button" wire:click="payLine({{ $line->id }})" class="ml-2 rounded bg-teal-700 px-2 py-1 text-white">Record payment</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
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
            <h2 class="mt-4 font-semibold">Audit</h2>
            <ul class="text-sm">
                @foreach($this->auditRows() as $log)
                    <li>{{ $log->created_at }} · {{ $log->action }} · {{ $log->actor_role }}</li>
                @endforeach
            </ul>
        @endif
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
