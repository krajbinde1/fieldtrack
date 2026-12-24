<x-filament-panels::page>
    @include('filament.partials.task-management-theme')
    @php $task = $this->task(); @endphp
    <div class="sn-task">
        <section class="sn-task-card">
            <h3>Task Information</h3>
            <p><strong>{{ $task['reference_number'] }}</strong> · {{ $task['title'] }}</p>
            <p>{{ $task['description'] ?: 'No description provided.' }}</p>
            <p class="sn-task-muted">{{ $task['center_name'] }} · {{ $task['priority_label'] }} · {{ $task['status_label'] }}</p>
            @if (! empty($task['is_overdue']))
                <p class="sn-task-status is-overdue">{{ $task['days_overdue'] }} {{ $task['days_overdue'] === 1 ? 'day' : 'days' }} overdue</p>
            @endif
            @if (! empty($task['has_steps']))
                <p class="sn-task-muted">{{ $task['progress_label'] }}</p>
                <div class="sn-task-progress"><span style="width: {{ (int) $task['progress_percent'] }}%"></span></div>
            @endif
        </section>
        <section class="sn-task-card">
            <h3>Task Steps</h3>
            @if (empty($task['has_steps']) && empty($task['can_manage_steps']))
                <p class="sn-task-muted">No steps have been added.</p>
            @endif
            @foreach ($task['steps'] ?? [] as $step)
                <div class="sn-task-step">
                    <div>
                        <strong>{{ $step['title'] }}</strong>
                        <small>{{ $step['status_label'] }}@if (! empty($step['completed_at_label'])) · {{ $step['completed_by_name'] }} · {{ $step['completed_at_label'] }}@endif</small>
                    </div>
                    @if (! empty($task['can_manage_steps']))
                        <div class="sn-task-step-actions">
                            <button type="button" class="sn-task-chip {{ $step['status'] === 'pending' ? 'is-on' : '' }}" wire:click="setStepStatus({{ $step['id'] }}, 'pending')">Pending</button>
                            <button type="button" class="sn-task-chip {{ $step['status'] === 'in_progress' ? 'is-on' : '' }}" wire:click="setStepStatus({{ $step['id'] }}, 'in_progress')">In Progress</button>
                            <button type="button" class="sn-task-chip {{ $step['status'] === 'completed' ? 'is-on' : '' }}" wire:click="setStepStatus({{ $step['id'] }}, 'completed')">Completed</button>
                            <button type="button" class="sn-task-chip" wire:click="moveStep({{ $step['id'] }}, -1)">Up</button>
                            <button type="button" class="sn-task-chip" wire:click="moveStep({{ $step['id'] }}, 1)">Down</button>
                            @if ($step['status'] !== 'completed')
                                <button type="button" class="sn-task-chip" wire:click="deleteStep({{ $step['id'] }})" wire:confirm="Delete this incomplete step?">Delete</button>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
            @if (! empty($task['can_manage_steps']))
                <label>Add Step
                    <input type="text" wire:model="newStepTitle" maxlength="255" placeholder="Enter a step name">
                </label>
                <button type="button" class="sn-task-btn" wire:click="addStep">Add Step</button>
            @endif
        </section>
        <section class="sn-task-card">
            <h3>Assignment Information</h3>
            <div class="sn-task-person">
                <span class="sn-task-avatar">
                    @if (! empty($task['assigned_by_photo_url']))
                        <img src="{{ $task['assigned_by_photo_url'] }}" alt="">
                    @else
                        {{ $task['assigned_by_initials'] }}
                    @endif
                </span>
                <div>
                    <strong>{{ $task['assigned_by_name'] }}</strong>
                    <small>Assigned By · {{ $task['assigned_by_designation'] }}</small>
                </div>
            </div>
            <div class="sn-task-arrow">↓</div>
            <div class="sn-task-person">
                <span class="sn-task-avatar">
                    @if (! empty($task['assignee_photo_url']))
                        <img src="{{ $task['assignee_photo_url'] }}" alt="">
                    @else
                        {{ $task['assignee_initials'] }}
                    @endif
                </span>
                <div>
                    <strong>{{ $task['assignee_name'] }}</strong>
                    <small>Assigned To · {{ $task['assignee_designation'] }}</small>
                </div>
            </div>
            <p>Assigned: {{ $task['assigned_at_label'] }}</p>
            <p>Due: {{ $task['due_date_label'] }}</p>
        </section>
        <section class="sn-task-card">
            <h3>Completion Information</h3>
            <p>Completed: {{ $task['completed_at_label'] ?: '—' }}</p>
            <p>Completed By: {{ $task['completed_by_name'] ?: '—' }}</p>
            <p>Remarks: {{ $task['completion_remarks'] ?: '—' }}</p>
            <p>{{ $task['completion_timing_label'] ?: '—' }}</p>
            @if (! empty($task['can_complete']))
                <label>Completion remarks<textarea wire:model="remarks" rows="3"></textarea></label>
                <button type="button" class="sn-task-btn" wire:click="complete">Mark Completed</button>
            @endif
        </section>
        <section class="sn-task-card">
            <h3>Activity History</h3>
            @foreach ($task['events'] as $event)
                <p>{{ $event['label'] }} · {{ $event['actor_name'] ?: 'System' }} · {{ $event['created_at_label'] }}</p>
            @endforeach
        </section>
    </div>
</x-filament-panels::page>
