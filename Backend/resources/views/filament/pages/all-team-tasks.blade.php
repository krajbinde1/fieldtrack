<x-filament-panels::page>
    @include('filament.partials.task-management-theme')
    <div class="sn-task">
        <div class="sn-task-chiprow">
            @foreach (['all' => 'All Tasks', 'assigned_by_me' => 'Assigned by Me', 'assigned_to_me' => 'Assigned to Me'] as $key => $label)
                <button type="button" class="sn-task-chip {{ $assignment === $key ? 'is-on' : '' }}" wire:click="$set('assignment', '{{ $key }}')">{{ $label }}</button>
            @endforeach
        </div>
        <div class="sn-task-chiprow">
            @foreach (['all' => 'All', 'pending' => 'Pending', 'completed' => 'Completed', 'overdue' => 'Overdue'] as $key => $label)
                <button type="button" class="sn-task-chip {{ $status === $key ? 'is-on' : '' }}" wire:click="$set('status', '{{ $key }}')">{{ $label }}</button>
            @endforeach
        </div>
        <div class="sn-task-panel sn-task-filters">
            <label>Search<input type="search" wire:model.live.debounce.300ms="search" placeholder="Title or employee"></label>
            <label>Project
                <select wire:model.live="projectId">
                    <option value="">All projects</option>
                    @foreach ($this->projectOptions() as $project)
                        <option value="{{ $project['id'] }}">{{ $project['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>Center
                <select wire:model.live="centerId">
                    <option value="">All centers</option>
                    @foreach ($this->centerOptions() as $center)
                        <option value="{{ $center['id'] }}">{{ $center['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>Priority
                <select wire:model.live="priority">
                    <option value="">All</option>
                    <option value="normal">Normal</option>
                    <option value="high">High</option>
                </select>
            </label>
            <label>Role / Designation<input type="text" wire:model.live.debounce.300ms="role" placeholder="Trainer, Center Manager"></label>
            <label>From<input type="date" wire:model.live="from"></label>
            <label>To<input type="date" wire:model.live="to"></label>
            <label>Assigned By
                <select wire:model.live="assignedById">
                    <option value="">Anyone</option>
                    @foreach ($this->peopleOptions() as $person)
                        <option value="{{ $person['id'] }}">{{ $person['name'] }} · {{ $person['designation'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>Assigned To
                <select wire:model.live="assigneeId">
                    <option value="">Anyone</option>
                    @foreach ($this->peopleOptions() as $person)
                        <option value="{{ $person['id'] }}">{{ $person['name'] }} · {{ $person['designation'] }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <button type="button" class="sn-task-btn secondary" wire:click="resetFilters">Reset Filters</button>
        <div class="sn-task-list">
            @forelse ($this->rows() as $task)
                @include('filament.partials.task-card', ['task' => $task, 'mine' => false])
            @empty
                <p class="sn-task-muted">No tasks match the current filters.</p>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
