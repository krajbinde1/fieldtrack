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
                    <p class="sn-admin-welcome-meta">{{ $overview['welcome']['date'] }} · {{ $overview['welcome']['user_name'] }}</p>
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
                <h3 class="sn-admin-section-title">Monthly Expense Trend</h3>
                @if (array_sum($overview['trend']['values']) <= 0)
                    <p class="sn-admin-empty">No approved expenses in the last six months for the selected filters.</p>
                @else
                    <div class="sn-admin-trend" role="img" aria-label="Last six months of expenses">
                        @foreach ($overview['trend']['labels'] as $index => $label)
                            @php
                                $value = $overview['trend']['values'][$index];
                                $heightPx = $value > 0 ? (int) max(8, round(($value / $overview['trend']['max']) * 148)) : 0;
                            @endphp
                            <div class="sn-admin-trend-col" title="{{ $label }}: {{ $overview['trend']['formatted'][$index] }}">
                                <strong class="sn-admin-trend-value">{{ $overview['trend']['formatted'][$index] }}</strong>
                                <div class="sn-admin-trend-bar-wrap">
                                    <div class="sn-admin-trend-bar" style="height: {{ $heightPx }}px"></div>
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
                                <th><button type="button" wire:click="sortBy('activity')">Today's Activity</button></th>
                                <th><button type="button" wire:click="sortBy('expenses')">Monthly Expenses</button></th>
                                <th><button type="button" wire:click="sortBy('pending_expenses')">Pending Expense Payments</button></th>
                                <th>View Center Dashboard</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($table['rows'] as $row)
                                <tr>
                                    <td>{{ $row['name'] }}</td>
                                    <td>{{ $row['employees'] }}</td>
                                    <td>{{ $row['attendance_label'] }}</td>
                                    <td>{{ $row['students'] }}</td>
                                    <td>{{ $row['activity'] }}</td>
                                    <td>{{ $row['expenses_label'] }}</td>
                                    <td>{{ $row['pending_expenses_label'] }}</td>
                                    <td>
                                        <button type="button" class="sn-admin-link" wire:click="openCenter({{ $row['id'] }}, 'dashboard')">View Center Dashboard</button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="sn-admin-empty">No centers match the current filters.</td>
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
