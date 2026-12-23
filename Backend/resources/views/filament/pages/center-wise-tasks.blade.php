<x-filament-panels::page>
    @include('filament.partials.task-management-theme')
    <div class="sn-task">
        <div class="sn-task-panel sn-task-filters">
            <label>Employee
                <select wire:model.live="assigneeId">
                    <option value="">All employees</option>
                    @foreach ($this->peopleOptions() as $person)
                        <option value="{{ $person['id'] }}">{{ $person['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>Role / Designation<input type="text" wire:model.live.debounce.300ms="role" placeholder="Trainer"></label>
            <label>Status
                <select wire:model.live="status">
                    <option value="all">All</option>
                    <option value="pending">Pending</option>
                    <option value="completed">Completed</option>
                    <option value="overdue">Overdue</option>
                </select>
            </label>
            <label>Priority
                <select wire:model.live="priority">
                    <option value="">All</option>
                    <option value="normal">Normal</option>
                    <option value="high">High</option>
                </select>
            </label>
            <label>From<input type="date" wire:model.live="from"></label>
            <label>To<input type="date" wire:model.live="to"></label>
        </div>
        <button type="button" class="sn-task-btn secondary" wire:click="resetFilters">Reset Filters</button>
        @if ($this->detail())
            @php $detail = $this->detail(); @endphp
            <button type="button" class="sn-task-btn secondary" wire:click="clearCenter">Back to centers</button>
            <div class="sn-task-card">
                <h3>{{ $detail['center']['name'] }}</h3>
                <p class="sn-task-muted">Total {{ $detail['counts']['total'] }} · Pending {{ $detail['counts']['pending'] }} · Completed {{ $detail['counts']['completed'] }} · Overdue {{ $detail['counts']['overdue'] }}</p>
            </div>
            <div class="sn-task-list">
                @foreach ($detail['employees'] as $person)
                    <article class="sn-task-card">
                        <strong>{{ $person['name'] }}</strong>
                        <p class="sn-task-muted">{{ $person['designation'] }} · {{ $person['center_label'] }}</p>
                        <p>Total {{ $person['total'] }} · Pending {{ $person['pending'] }} · Completed {{ $person['completed'] }} · Overdue {{ $person['overdue'] }}</p>
                    </article>
                @endforeach
            </div>
            <div class="sn-task-list">
                @foreach ($detail['tasks'] as $task)
                    @include('filament.partials.task-card', ['task' => $task, 'mine' => false])
                @endforeach
            </div>
        @else
            <div class="sn-task-list">
                @foreach ($this->summaries() as $center)
                    <button type="button" class="sn-task-card" wire:click="openCenter({{ $center['id'] }})" style="text-align:left; cursor:pointer;">
                        <strong>{{ $center['name'] }}</strong>
                        <p class="sn-task-muted">Total: {{ $center['total'] }} · Pending: {{ $center['pending'] }} · Completed: {{ $center['completed'] }} · Overdue: {{ $center['overdue'] }}</p>
                        <div class="sn-task-progress"><span style="width: {{ $center['total'] > 0 ? (int) round(($center['completed'] / $center['total']) * 100) : 0 }}%"></span></div>
                    </button>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
