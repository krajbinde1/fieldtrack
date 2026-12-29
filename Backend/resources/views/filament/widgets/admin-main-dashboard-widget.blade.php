@php
    $payload = $this->dashboard();
    $overview = $payload['overview'];
    $table = $payload['table'];
    $options = $payload['options'];
    $months = [1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'];
@endphp

<x-filament-widgets::widget>
    <div class="sn-admin-dash" wire:loading.class="is-loading">
        <div class="sn-admin-dash-loading" wire:loading.flex>Loading dashboard…</div>

        @if ($this->error)
            <div class="sn-admin-dash-error" role="alert">{{ $this->error }}</div>
        @elseif ($overview)
            <header class="sn-admin-welcome">
                <div>
                    <p class="sn-admin-kicker">{{ $overview['welcome']['subtitle'] }}</p>
                    <h2>{{ $overview['welcome']['title'] }}</h2>
                    <p class="sn-admin-welcome-meta">{{ $overview['welcome']['date'] }} · {{ $overview['welcome']['role'] ?? 'Administrator' }} · {{ $overview['welcome']['user_name'] }}</p>
                </div>
            </header>

            <section class="sn-admin-filter-card" aria-label="Dashboard filters">
                <div class="sn-admin-filters">
                    <label>
                        <span>Project</span>
                        <select wire:model.live="projectId">
                            <option value="">All Projects</option>
                            @foreach ($options['projects'] as $project)
                                <option value="{{ $project['id'] }}">{{ $project['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <span>Center</span>
                        <select wire:model.live="centerId">
                            <option value="">All Centers</option>
                            @foreach ($options['centers'] as $center)
                                <option value="{{ $center['id'] }}">{{ $center['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <span>Month</span>
                        <select wire:model.live="month">
                            @foreach ($months as $number => $label)
                                <option value="{{ $number }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <span>Year</span>
                        <select wire:model.live="year">
                            @foreach ($options['years'] as $year)
                                <option value="{{ $year }}">{{ $year }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="button" class="sn-admin-reset" wire:click="resetFilters">Reset Filters</button>
                </div>
            </section>

            <section>
                <h3 class="sn-admin-section-title">Organization Overview</h3>
                <div class="sn-admin-kpi-grid">
                    @foreach ($overview['kpis'] as $card)
                        @php
                            $selectCenter = $card['select_center'] ?? null;
                        @endphp
                        @if ($selectCenter)
                            <button type="button" class="sn-admin-kpi sn-admin-kpi--{{ $card['tone'] }}" wire:click="openFiltered(@js($card['url']), {{ (int) $selectCenter }})">
                                @include('filament.widgets.partials.admin-kpi-card', ['card' => $card])
                            </button>
                        @else
                            <a href="{{ $card['url'] }}" class="sn-admin-kpi sn-admin-kpi--{{ $card['tone'] }}">
                                @include('filament.widgets.partials.admin-kpi-card', ['card' => $card])
                            </a>
                        @endif
                    @endforeach
                </div>
            </section>

            <section>
                <h3 class="sn-admin-section-title">Financial Overview</h3>
                <div class="sn-admin-finance-grid">
                    @foreach ($overview['finance'] as $card)
                        <a href="{{ $card['url'] }}" class="sn-admin-kpi sn-admin-kpi--{{ $card['tone'] }}">
                            @include('filament.widgets.partials.admin-kpi-card', ['card' => $card])
                        </a>
                    @endforeach
                </div>
            </section>

            <section class="sn-admin-panel">
                <div class="sn-admin-table-head">
                    <h3 class="sn-admin-section-title">Center Budget & Fund Management</h3>
                    <a href="{{ $overview['interest']['report_url'] ?? '#' }}" class="sn-admin-link">View Budget Report</a>
                </div>
                <p class="sn-admin-welcome-meta">Available budget and company principal as of {{ $overview['interest']['as_of'] ?? 'today' }}. Interest is charged only on outstanding company principal.</p>
                <div class="sn-admin-finance-grid">
                    @foreach (($overview['interest']['cards'] ?? []) as $card)
                        <div class="sn-admin-kpi sn-admin-kpi--slate">
                            <span class="sn-admin-kpi-value has-exact" tabindex="0" title="Exact amount: {{ $card['exact'] }}" data-exact="Exact amount: {{ $card['exact'] }}">{{ $card['value'] }}</span>
                            <span class="sn-admin-kpi-label">{{ $card['label'] }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="sn-admin-hub-kpis" style="margin-top:8px;">
                    @foreach (($overview['interest']['links'] ?? []) as $link)
                        <div><span>{{ $link['label'] }}</span><strong>{{ $link['value'] }}</strong></div>
                    @endforeach
                </div>
            </section>

            <div class="sn-admin-split">
                <section class="sn-admin-panel">
                    <h3 class="sn-admin-section-title">Pending Actions</h3>
                    <ul class="sn-admin-pending">
                        @foreach ($overview['pending'] as $row)
                            <li>
                                <a href="{{ $row['url'] }}">
                                    <span class="sn-admin-pending-icon sn-admin-pending-icon--{{ $row['tone'] ?? 'navy' }}" aria-hidden="true">
                                        @include('filament.widgets.partials.admin-kpi-icon', ['icon' => $row['icon'] ?? 'activity'])
                                    </span>
                                    <span class="sn-admin-pending-label">{{ $row['label'] }}</span>
                                    <strong>{{ $row['count'] }}</strong>
                                    <span class="sn-admin-pending-chevron" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section class="sn-admin-panel">
                    <h3 class="sn-admin-section-title">Attendance Overview</h3>
                    @include('filament.widgets.partials.admin-attendance-donut', ['overview' => $overview])
                </section>
            </div>

            <section class="sn-admin-panel">
                <h3 class="sn-admin-section-title">Monthly Income vs Expenses Trend</h3>
                <p class="sn-admin-welcome-meta">Income: {{ $overview['trend']['income_basis'] ?? 'Recorded center income' }}. Expenses: {{ $overview['trend']['expense_basis'] ?? 'Approved expense items' }}. Approved expenses are reporting values, not cash payments.</p>
                @if (array_sum($overview['trend']['expense_values'] ?? $overview['trend']['values']) <= 0 && array_sum($overview['trend']['income_values'] ?? []) <= 0)
                    <p class="sn-admin-empty">No recorded income or approved expenses in the last six months for the selected filters.</p>
                @else
                    <div class="sn-admin-trend" role="img" aria-label="Last six months of income versus expenses">
                        @foreach ($overview['trend']['labels'] as $index => $label)
                            @php
                                $expense = $overview['trend']['expense_values'][$index] ?? $overview['trend']['values'][$index];
                                $income = $overview['trend']['income_values'][$index] ?? 0;
                                $expenseHeight = $expense > 0 ? (int) max(6, round(($expense / $overview['trend']['max']) * 88)) : 0;
                                $incomeHeight = $income > 0 ? (int) max(6, round(($income / $overview['trend']['max']) * 88)) : 0;
                            @endphp
                            <div class="sn-admin-trend-col" title="{{ $label }} · Income {{ $overview['trend']['income_formatted'][$index] ?? '' }} · Expenses {{ $overview['trend']['expense_formatted'][$index] ?? $overview['trend']['formatted'][$index] }}">
                                <strong class="sn-admin-trend-value">{{ $overview['trend']['income_formatted'][$index] ?? '' }} / {{ $overview['trend']['expense_formatted'][$index] ?? $overview['trend']['formatted'][$index] }}</strong>
                                <div class="sn-admin-trend-bar-wrap sn-admin-trend-bar-wrap--dual">
                                    <div class="sn-admin-trend-bar sn-admin-trend-bar--income" style="height: {{ $incomeHeight }}px"></div>
                                    <div class="sn-admin-trend-bar" style="height: {{ $expenseHeight }}px"></div>
                                </div>
                                <span>{{ $label }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="sn-admin-panel">
                <div class="sn-admin-table-head">
                    <h3 class="sn-admin-section-title">Center-wise Performance</h3>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search centers" aria-label="Search centers">
                </div>
                <div class="sn-admin-table-wrap">
                    <table class="sn-admin-table">
                        <thead>
                            <tr>
                                <th><button type="button" wire:click="sortBy('name')">Center Name</button></th>
                                <th><button type="button" wire:click="sortBy('employees')">Total Employees</button></th>
                                <th><button type="button" wire:click="sortBy('attendance')">Today's Attendance</button></th>
                                <th><button type="button" wire:click="sortBy('students')">Active Students</button></th>
                                <th><button type="button" wire:click="sortBy('expenses')">Monthly Expenses</button></th>
                                <th><button type="button" wire:click="sortBy('pending_expenses')">Pending Expense Payments</button></th>
                                <th><button type="button" wire:click="sortBy('income')">Total Income</button></th>
                                <th><button type="button" wire:click="sortBy('accrued_interest')">Accrued Interest</button></th>
                                <th><button type="button" wire:click="sortBy('net_outstanding')">Net Outstanding</button></th>
                                <th>View Center Dashboard</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($table['rows'] as $row)
                                <tr>
                                    <td><button type="button" class="sn-admin-link" wire:click="openCenter({{ $row['id'] }}, 'dashboard')">{{ $row['name'] }}</button></td>
                                    <td>{{ $row['employees'] }}</td>
                                    <td>{{ $row['attendance_label'] }}</td>
                                    <td>{{ $row['students'] }}</td>
                                    <td>{{ $row['expenses_label'] }}</td>
                                    <td>{{ $row['pending_expenses_label'] }}</td>
                                    <td>{{ $row['income_label'] ?? '₹0.00' }}</td>
                                    <td>{{ $row['accrued_interest_label'] ?? '₹0.00' }}</td>
                                    <td>{{ $row['net_outstanding_label'] ?? '₹0.00' }}</td>
                                    <td>
                                        <button type="button" class="sn-admin-link" wire:click="openCenter({{ $row['id'] }}, 'dashboard')">View Center Dashboard</button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="sn-admin-empty">No centers match the current filters.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($table['last_page'] > 1)
                    <div class="sn-admin-pager">
                        <button type="button" wire:click="goToPage({{ max(1, $table['page'] - 1) }})" @disabled($table['page'] <= 1)>Previous</button>
                        <span>Page {{ $table['page'] }} of {{ $table['last_page'] }}</span>
                        <button type="button" wire:click="goToPage({{ min($table['last_page'], $table['page'] + 1) }})" @disabled($table['page'] >= $table['last_page'])>Next</button>
                    </div>
                @endif
            </section>

            <section>
                <h3 class="sn-admin-section-title">Quick Actions</h3>
                <div class="sn-admin-actions">
                    @forelse ($overview['quick_actions'] as $action)
                        <a href="{{ $action['url'] }}">
                            <span class="sn-admin-action-icon" aria-hidden="true">
                                @include('filament.widgets.partials.admin-kpi-icon', ['icon' => $action['icon'] ?? 'reports'])
                            </span>
                            <span>{{ $action['label'] }}</span>
                        </a>
                    @empty
                        <p class="sn-admin-empty">No quick actions are available for this account.</p>
                    @endforelse
                </div>
            </section>
        @endif
    </div>
</x-filament-widgets::widget>
