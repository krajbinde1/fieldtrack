<article class="sn-task-card sn-task-item">
    <div class="sn-task-item-head">
        <div>
            <h3>{{ $task['title'] }}</h3>
            @if (! empty($mine) && ! empty($task['description']))
                <p>{{ $task['description'] }}</p>
            @endif
            <p class="sn-task-muted">{{ $task['center_name'] }} · {{ $task['priority_label'] }} · Due {{ $task['due_date_label'] }}</p>
            @if (! empty($task['has_steps']))
                <p class="sn-task-muted">{{ $task['progress_label'] }}</p>
                <div class="sn-task-progress"><span style="width: {{ (int) $task['progress_percent'] }}%"></span></div>
            @endif
        </div>
        <span class="sn-task-status is-{{ $task['status_bucket'] }}">
            {{ $task['status_label'] }}
            @if (! empty($task['days_overdue']))
                · {{ $task['days_overdue'] }} {{ $task['days_overdue'] === 1 ? 'day' : 'days' }} overdue
            @endif
        </span>
    </div>
    <div class="sn-task-meta">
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
    </div>
    <p class="sn-task-muted">Assigned {{ $task['assigned_at_label'] ?: $task['assigned_date_label'] }}@if (! empty($task['completed_at_label'])) · Completed {{ $task['completed_at_label'] }}@endif</p>
    <div class="sn-task-actions">
        <a class="sn-task-btn secondary" href="{{ \App\Filament\Pages\TaskDetails::getUrl(['task' => $task['id']]) }}">View Task Details</a>
        @if (! empty($mine) && ! empty($task['can_complete']))
            <button type="button" wire:click="complete({{ $task['id'] }})">Mark Completed</button>
        @endif
    </div>
</article>
