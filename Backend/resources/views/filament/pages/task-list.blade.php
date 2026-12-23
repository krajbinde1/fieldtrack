<x-filament-panels::page>
    @include('filament.partials.task-management-theme')
    <div class="sn-task">
        <div class="sn-task-chiprow">
            @foreach (['all' => 'All', 'pending' => 'Pending', 'completed' => 'Completed', 'overdue' => 'Overdue'] as $key => $label)
                <button type="button" class="sn-task-chip {{ $this->filter === $key ? 'is-on' : '' }}" wire:click="setFilter('{{ $key }}')">{{ $label }}</button>
            @endforeach
        </div>
        @if ($this->listMode() === 'mine')
            <label class="sn-task-panel">Completion remarks
                <textarea wire:model="remarks" rows="2" placeholder="Optional remarks when marking a task completed"></textarea>
            </label>
        @endif
        <div class="sn-task-list">
            @forelse ($this->rows() as $task)
                @include('filament.partials.task-card', ['task' => $task, 'mine' => $this->listMode() === 'mine'])
            @empty
                <p class="sn-task-muted">No tasks in this list.</p>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
