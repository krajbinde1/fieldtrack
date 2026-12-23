@php($run = $this->currentRun())
@php($cards = $this->monthlyCards())
@php($user = auth()->user())
<section class="sn-payroll-card">
    <h2 class="sn-payroll-card-title">Generate Salary</h2>
    <p class="sn-payroll-card-desc">{{ $run?->statusLabel() ?? 'Select a center and load the month.' }} · {{ $run?->responsibleRole() ?? 'Center Manager' }} · {{ $run?->nextAction() ?? 'Load the eligible employees for this center and month.' }}</p>
    <ol class="sn-steps">
        @foreach($this->workflowSteps() as $step)
            <li class="sn-step is-{{ $step['state'] }}">
                <span class="sn-step-mark">{{ $step['state'] === 'done' ? '✓' : ($loop->iteration) }}</span>
                <span>{{ $step['label'] }}</span>
            </li>
        @endforeach
    </ol>
    <div class="sn-payroll-kpis">
        @foreach([
            'eligible' => 'Total eligible employees',
            'attendance_pending' => 'Attendance verification pending',
            'salary_pending' => 'Salary calculation pending',
            'manager_pending' => 'Center manager verification pending',
            'coordinator_pending' => 'Coordinator approval pending',
            'director_pending' => 'Director approval pending',
            'finance_pending' => 'Finance payment pending',
            'paid_employees' => 'Paid employees',
            'gross' => 'Total gross salary',
            'deductions' => 'Total deductions',
            'net' => 'Total net payable',
            'paid_amount' => 'Total paid amount',
        ] as $key => $label)
            <div class="sn-payroll-kpi">
                <p class="sn-payroll-kpi-label">{{ $label }}</p>
                <p class="sn-payroll-kpi-value">{{ $cards[$key] ?? 0 }}</p>
            </div>
        @endforeach
    </div>
</section>

@if($run === null)
    <div class="sn-payroll-panel">
        <p class="sn-payroll-panel-title">No payroll has been loaded for this center and month.</p>
        @if($user?->isCenterManager() || $user?->isAdmin())
            <button type="button" wire:click="preparePayroll" class="sn-payroll-btn is-primary">Load eligible employees</button>
        @else
            <p>A center manager loads the month. You can review it after that.</p>
        @endif
    </div>
@else
    <section class="sn-payroll-card">
        <h2 class="sn-payroll-card-title">Attendance</h2>
        <div class="sn-sheet-scroll">
            <table class="sn-sheet">
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th class="sn-num">Working</th>
                        <th class="sn-num">Present</th>
                        <th class="sn-num">Absent</th>
                        <th class="sn-num">Half</th>
                        <th class="sn-num">Leave</th>
                        <th class="sn-num">Weekly off</th>
                        <th class="sn-num">Holiday</th>
                        <th class="sn-num">Corrections</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($this->attendancePreview() as $row)
                        <tr>
                            <td class="sn-name">{{ $row['name'] }}</td>
                            <td class="sn-num">{{ $row['working'] }}</td>
                            <td class="sn-num">{{ $row['present'] }}</td>
                            <td class="sn-num">{{ $row['absent'] }}</td>
                            <td class="sn-num">{{ $row['half'] }}</td>
                            <td class="sn-num">{{ $row['leave'] }}</td>
                            <td class="sn-num">{{ $row['weekly'] }}</td>
                            <td class="sn-num">{{ $row['holidays'] }}</td>
                            <td class="sn-num">{{ $row['corrections'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9">No eligible employees for this payroll month.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="sn-payroll-card-desc">Use Attendance Correction to change a day. Attendance is verified before salary is calculated.</p>
    </section>

    @if($run->lines->isNotEmpty())
        <section class="sn-payroll-card">
            <h2 class="sn-payroll-card-title">Salary sheet</h2>
            <div class="sn-sheet-scroll">
                <table class="sn-sheet">
                    <thead>
                        <tr>
                            <th>Photo</th>
                            <th>Employee</th>
                            <th>Designation</th>
                            <th class="sn-num">Gross</th>
                            <th class="sn-num">Calendar</th>
                            <th class="sn-num">Present</th>
                            <th class="sn-num">Half</th>
                            <th class="sn-num">Sundays</th>
                            <th class="sn-num">Holidays</th>
                            <th class="sn-num">Paid leave</th>
                            <th class="sn-num">Absent</th>
                            <th class="sn-num">Unpaid leave</th>
                            <th class="sn-num">Payable</th>
                            <th class="sn-num">Attendance deduction</th>
                            <th class="sn-num">Fixed deductions</th>
                            <th class="sn-num">Advance recovery</th>
                            <th class="sn-num">Adjustments</th>
                            <th class="sn-num">Net</th>
                            <th>Payment</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($run->lines as $line)
                            @continue($this->employeeId && (int) $line->employee_id !== (int) $this->employeeId)
                            <tr>
                                <td>
                                    @if(! empty($line->snapshot['profile_photo_url']))
                                        <img src="{{ $line->snapshot['profile_photo_url'] }}" alt="" class="ft-centers-avatar">
                                    @else
                                        <span class="ft-centers-avatar is-initials">{{ app(\App\Services\ProfilePhotoService::class)->initials($line->employee_name) }}</span>
                                    @endif
                                </td>
                                <td class="sn-name">
                                    {{ $line->employee_name }}
                                    @if(! empty($line->snapshot['salary_review_required']) || ! empty($line->snapshot['missing_salary']))
                                        <br><span class="sn-payroll-card-desc">Salary review required</span>
                                    @endif
                                    @if($label = $this->bankLabel($line))<br><span class="sn-payroll-card-desc">{{ $label }}</span>@endif
                                </td>
                                <td>{{ $line->designation }}</td>
                                <td class="sn-num">{{ $line->monthly_gross }}</td>
                                <td class="sn-num">{{ $line->snapshot['calendar_days'] ?? '' }}</td>
                                <td class="sn-num">{{ $line->snapshot['present_days'] ?? '' }}</td>
                                <td class="sn-num">{{ $line->snapshot['half_days'] ?? '' }}</td>
                                <td class="sn-num">{{ $line->snapshot['weekly_offs'] ?? '' }}</td>
                                <td class="sn-num">{{ $line->snapshot['paid_holidays'] ?? '' }}</td>
                                <td class="sn-num">{{ $line->snapshot['paid_leave_days'] ?? '' }}</td>
                                <td class="sn-num">{{ $line->snapshot['absent_days'] ?? '' }}</td>
                                <td class="sn-num">{{ $line->snapshot['unpaid_leave_days'] ?? '' }}</td>
                                <td class="sn-num">{{ $line->snapshot['payable_days'] ?? '' }}</td>
                                <td class="sn-num">{{ $line->attendance_deduction }}</td>
                                <td class="sn-num">{{ $line->snapshot['fixed_deductions'] ?? '0.00' }}</td>
                                <td class="sn-num">{{ $line->advance_recovery }}</td>
                                <td class="sn-num">{{ $line->additional_earnings }}</td>
                                <td class="sn-num">{{ $line->net_payable }}</td>
                                <td>
                                    <span class="sn-status">{{ $line->payment_status }}</span>
                                    @if($user?->isFinanceTeam() && in_array($run->status, [\App\Models\PayrollRun::APPROVED, \App\Models\PayrollRun::PARTIALLY_PAID], true) && in_array($line->payment_status, ['unpaid', 'partial'], true))
                                        <button type="button" wire:click="payLine({{ $line->id }})" class="sn-payroll-btn is-primary is-sm">Mark as paid</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="17">Totals</td>
                            <td class="sn-num">{{ $run->totals['net_payable'] ?? '0.00' }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    @endif

    <div class="sn-payroll-actions">
        @if($user?->isCenterManager() || $user?->isAdmin())
            @if($run->status === \App\Models\PayrollRun::ATTENDANCE_PENDING)
                <button type="button" wire:click="verifyAttendance" class="sn-payroll-btn is-primary">Verify attendance</button>
            @endif
            @if($run->status === \App\Models\PayrollRun::ATTENDANCE_VERIFIED)
                <button type="button" wire:click="calculatePayroll" class="sn-payroll-btn is-primary">Calculate salary</button>
            @endif
            @if(in_array($run->status, [\App\Models\PayrollRun::RETURNED, \App\Models\PayrollRun::REJECTED], true))
                <button type="button" wire:click="verifyAttendance" class="sn-payroll-btn is-primary">Verify corrected attendance</button>
            @endif
            @if(in_array($run->status, [\App\Models\PayrollRun::SALARY_CALCULATED, \App\Models\PayrollRun::DRAFT], true))
                <button type="button" wire:click="calculatePayroll" class="sn-payroll-btn is-secondary">Save Draft</button>
                <button type="button" wire:click="submitRun({{ $run->id }})" class="sn-payroll-btn is-primary">Submit for Approval</button>
                <button type="button" wire:click="calculatePayroll" class="sn-payroll-btn is-secondary">Recalculate</button>
            @endif
        @endif
        @if($user?->isCenterCoordinator() && $run->status === \App\Models\PayrollRun::PENDING_COORDINATOR)
            <button type="button" wire:click="decideRun({{ $run->id }}, 'approve')" class="sn-payroll-btn is-primary">Approve for director</button>
            <button type="button" wire:click="decideRun({{ $run->id }}, 'return')" class="sn-payroll-btn is-warning">Return for correction</button>
        @endif
        @if($user?->isDirector() && $run->status === \App\Models\PayrollRun::PENDING_DIRECTOR)
            <button type="button" wire:click="decideRun({{ $run->id }}, 'approve')" class="sn-payroll-btn is-primary">Final approval</button>
            <button type="button" wire:click="decideRun({{ $run->id }}, 'return')" class="sn-payroll-btn is-warning">Return for correction</button>
        @endif
        <a class="sn-payroll-btn is-secondary" href="{{ route('admin.payroll.sheet.pdf', $run) }}">PDF</a>
        <a class="sn-payroll-btn is-secondary" href="{{ route('admin.payroll.sheet.xlsx', $run) }}">Excel</a>
    </div>
    @if($user?->isCenterManager() || $user?->isAdmin() || $user?->isCenterCoordinator() || $user?->isDirector())
        <label class="sn-payroll-field">Remarks
            <input wire:model="revisionReason" class="sn-payroll-control" placeholder="Required when returning payroll">
        </label>
    @endif
    @if($user?->isFinanceTeam() && in_array($run->status, [\App\Models\PayrollRun::APPROVED, \App\Models\PayrollRun::PARTIALLY_PAID], true))
        <section class="sn-payroll-card">
            <h2 class="sn-payroll-card-title">Payment details</h2>
            <p class="sn-payroll-card-desc">Record the approved net salary. Finance cannot change the approved calculation or approve payroll.</p>
            <div class="sn-payroll-form-grid is-3">
                <label class="sn-payroll-field">Mode
                    <select wire:model="paymentMode" class="sn-payroll-control">
                        <option value="neft">NEFT</option><option value="rtgs">RTGS</option><option value="imps">IMPS</option><option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option><option value="other">Other</option>
                    </select>
                </label>
                <label class="sn-payroll-field">Transaction reference
                    <input wire:model="paymentReference" class="sn-payroll-control" placeholder="UTR or reference">
                </label>
                <label class="sn-payroll-field">Payment date
                    <input type="date" wire:model="paymentDate" class="sn-payroll-control">
                </label>
                <label class="sn-payroll-field">Payment remarks
                    <input wire:model="paymentRemarks" class="sn-payroll-control">
                </label>
            </div>
        </section>
    @endif

    <section class="sn-payroll-card">
        <h2 class="sn-payroll-card-title">Verification history</h2>
        <ul class="sn-payroll-simple-list">
            @forelse($this->workflowHistory() as $event)
                <li>{{ $event->created_at?->format('d M Y H:i') }} · {{ str_replace('_', ' ', $event->action) }} · {{ $event->actor_role }} @if($event->reason) · {{ $event->reason }} @endif</li>
            @empty
                <li>No payroll decisions have been recorded for this month.</li>
            @endforelse
        </ul>
    </section>
@endif
