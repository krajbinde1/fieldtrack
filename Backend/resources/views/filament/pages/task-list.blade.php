<x-filament-panels::page>
    <div class="ft-tasks">
        <div class="ft-task-filters" role="tablist">
            @foreach (['all' => 'All', 'pending' => 'Pending', 'completed' => 'Completed', 'overdue' => 'Overdue'] as $key => $label)
                <button
                    type="button"
                    class="ft-task-filter {{ $this->filter === $key ? 'is-on' : '' }}"
                    wire:click="setFilter('{{ $key }}')"
                >{{ $label }}</button>
            @endforeach
        </div>

        <div class="ft-task-list">
            @forelse ($this->rows() as $task)
                <article class="ft-task {{ $task['status'] === 'completed' ? 'is-done' : '' }} {{ $task['is_overdue'] ? 'is-overdue' : '' }}">
                    @if ($this->listMode() === 'mine')
                        <button
                            type="button"
                            class="ft-task-check {{ $task['status'] === 'completed' ? 'is-done' : '' }}"
                            wire:click="toggle({{ $task['id'] }})"
                            aria-label="{{ $task['status'] === 'completed' ? 'Mark pending' : 'Mark completed' }}"
                        ></button>
                    @else
                        <span class="ft-task-check {{ $task['status'] === 'completed' ? 'is-done' : '' }}" aria-hidden="true"></span>
                    @endif
                    <div class="ft-task-body">
                        <div class="ft-task-title-row">
                            <h3>{{ $task['title'] }}</h3>
                            <span class="ft-task-priority {{ $task['priority'] === 'high' ? 'is-high' : '' }}">{{ $task['priority_label'] }}</span>
                        </div>
                        @if (filled($task['description']))
                            <p>{{ $task['description'] }}</p>
                        @endif
                        <div class="ft-task-meta">
                            @if ($this->listMode() === 'mine')
                                <span>Assigned by {{ $task['assigned_by_name'] ?: '—' }}</span>
                            @else
                                <span>Assigned to {{ $task['assignee_name'] ?: '—' }}</span>
                            @endif
                            <span class="{{ $task['is_overdue'] ? 'is-late' : '' }}">Due {{ $task['due_date_label'] }}</span>
                            <span>{{ $task['center_name'] }}</span>
                            <span class="ft-task-status">{{ $task['status_label'] }}</span>
                            @if ($task['completed_at_label'])
                                <span>Completed {{ $task['completed_at_label'] }}</span>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <p class="ft-task-empty">No tasks in this list.</p>
            @endforelse
        </div>
    </div>

    <style>
        .ft-tasks { display: flex; flex-direction: column; gap: 0.8rem; max-width: 46rem; }
        .ft-task-filters { display: flex; flex-wrap: wrap; gap: 0.4rem; }
        .ft-task-filter {
            border: 1px solid #e2e8f0; background: #fff; color: #334155; border-radius: 999px;
            padding: 0.35rem 0.75rem; font-size: 0.82rem; font-weight: 700; cursor: pointer;
        }
        .ft-task-filter.is-on { background: #0f766e; border-color: #0f766e; color: #fff; }
        .ft-task-list { display: flex; flex-direction: column; gap: 0.45rem; }
        .ft-task {
            display: flex; gap: 0.75rem; align-items: flex-start; background: #fff;
            border: 1px solid #e2e8f0; border-radius: 14px; padding: 0.8rem 0.9rem;
        }
        .ft-task.is-overdue { border-color: #fecaca; }
        .ft-task-check {
            width: 1.35rem; height: 1.35rem; margin-top: 0.1rem; border-radius: 999px; border: 2px solid #94a3b8;
            background: #fff; flex: 0 0 auto; cursor: pointer; padding: 0;
        }
        .ft-task-check.is-done { border-color: #0f766e; background: #0f766e; box-shadow: inset 0 0 0 3px #fff; }
        .ft-task-body { min-width: 0; flex: 1; }
        .ft-task-title-row { display: flex; justify-content: space-between; gap: 0.6rem; align-items: flex-start; }
        .ft-task h3 { margin: 0; font-size: 0.98rem; font-weight: 750; color: #0f172a; }
        .ft-task.is-done h3 { color: #64748b; text-decoration: line-through; }
        .ft-task p { margin: 0.25rem 0 0; color: #475569; font-size: 0.86rem; white-space: pre-line; }
        .ft-task-priority { border-radius: 999px; background: #f1f5f9; color: #475569; font-size: 0.72rem; font-weight: 800; padding: 0.15rem 0.45rem; }
        .ft-task-priority.is-high { background: #fee2e2; color: #b91c1c; }
        .ft-task-meta { display: flex; flex-wrap: wrap; gap: 0.35rem 0.7rem; margin-top: 0.4rem; color: #64748b; font-size: 0.78rem; font-weight: 650; }
        .ft-task-meta .is-late, .ft-task.is-overdue .ft-task-status { color: #b91c1c; }
        .ft-task-empty { margin: 0.4rem 0; color: #64748b; }
    </style>
</x-filament-panels::page>
