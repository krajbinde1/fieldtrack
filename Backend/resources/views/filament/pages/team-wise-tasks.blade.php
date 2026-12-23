<x-filament-panels::page>
    @include('filament.partials.task-management-theme')
    <div class="sn-task">
        <div class="sn-task-panel sn-task-filters">
            <label>Center
                <select wire:model.live="centerId">
                    <option value="">All centers</option>
                    @foreach ($this->centerOptions() as $center)
                        <option value="{{ $center['id'] }}">{{ $center['name'] }}</option>
                    @endforeach
                </select>
            </label>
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
            <button type="button" class="sn-task-btn secondary" wire:click="clearPerson">Back to team</button>
            <div class="sn-task-card sn-task-person">
                <span class="sn-task-avatar">
                    @if (! empty($detail['person']['photo_url']))
                        <img src="{{ $detail['person']['photo_url'] }}" alt="">
                    @else
                        {{ $detail['person']['initials'] }}
                    @endif
                </span>
                <div>
                    <strong>{{ $detail['person']['name'] }}</strong>
                    <small>{{ $detail['person']['designation'] }}</small>
                </div>
            </div>
            <p class="sn-task-muted">Total {{ $detail['counts']['total'] }} · Pending {{ $detail['counts']['pending'] }} · Completed {{ $detail['counts']['completed'] }} · Overdue {{ $detail['counts']['overdue'] }}</p>
            <div class="sn-task-list">
                @foreach ($detail['tasks'] as $task)
                    @include('filament.partials.task-card', ['task' => $task, 'mine' => false])
                @endforeach
            </div>
        @else
            <div class="sn-task-list">
                @foreach ($this->summaries() as $person)
                    <button type="button" class="sn-task-card sn-task-person" wire:click="openPerson({{ $person['id'] }})" style="width:100%; text-align:left; cursor:pointer;">
                        <span class="sn-task-avatar">
                            @if (! empty($person['photo_url']))
                                <img src="{{ $person['photo_url'] }}" alt="">
                            @else
                                {{ $person['initials'] }}
                            @endif
                        </span>
                        <div>
                            <strong>{{ $person['name'] }}</strong>
                            <small>{{ $person['designation'] }} · {{ $person['center_label'] }}</small>
                            <p class="sn-task-muted">Total {{ $person['total'] }} · Pending {{ $person['pending'] }} · Completed {{ $person['completed'] }} · Overdue {{ $person['overdue'] }}</p>
                        </div>
                    </button>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
