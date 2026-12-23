<x-filament-panels::page>
    @include('filament.partials.task-management-theme')
    <form wire:submit="save" class="sn-task sn-task-card sn-task-form">
        <label class="full">Task Title<input type="text" wire:model="titleText" maxlength="160" required></label>
        <label class="full">Description<textarea wire:model="description" rows="4" maxlength="2000"></textarea></label>
        <label>Center
            <select wire:model.live="centerId" required>
                <option value="">Select a center</option>
                @foreach ($this->centerOptions() as $center)
                    <option value="{{ $center['id'] }}">{{ $center['name'] }}</option>
                @endforeach
            </select>
        </label>
        <label>Assign To Role
            <select wire:model.live="assigneeRole" required @disabled($centerId === null)>
                <option value="">Select a role</option>
                @foreach ($this->roleOptions() as $role)
                    <option value="{{ $role['value'] }}">{{ $role['label'] }}</option>
                @endforeach
            </select>
        </label>
        <label class="full">Search employee
            <input type="search" wire:model.live.debounce.250ms="assigneeSearch" placeholder="Name or designation" @disabled($centerId === null || $assigneeRole === '')>
        </label>
        <label class="full">Assign To Employee
            <select wire:model="assigneeId" required @disabled($centerId === null || $assigneeRole === '')>
                <option value="">Select a team member</option>
                @foreach ($this->assigneeOptions() as $person)
                    <option value="{{ $person['id'] }}">{{ $person['name'] }} · {{ $person['designation'] }}</option>
                @endforeach
            </select>
        </label>
        @if ($assigneeId)
            @php $selected = collect($this->assigneeOptions())->firstWhere('id', $assigneeId); @endphp
            @if ($selected)
                <div class="sn-task-person full">
                    <span class="sn-task-avatar">
                        @if (! empty($selected['photo_url']))
                            <img src="{{ $selected['photo_url'] }}" alt="">
                        @else
                            {{ $selected['initials'] }}
                        @endif
                    </span>
                    <div>
                        <strong>{{ $selected['name'] }}</strong>
                        <small>{{ $selected['designation'] }}</small>
                    </div>
                </div>
            @endif
        @endif
        <label>Due Date<input type="date" wire:model="dueDate" required></label>
        <label>Priority
            <select wire:model="priority">
                <option value="normal">Normal</option>
                <option value="high">High</option>
            </select>
        </label>
        <label>Assigned By Name<input type="text" value="{{ $this->assignedByName() }}" readonly></label>
        <label>Assigned By Designation<input type="text" value="{{ $this->assignedByDesignation() }}" readonly></label>
        <label class="full">Assigned Date<input type="text" value="{{ $this->assignedDateLabel() }}" readonly></label>
        <div class="sn-task-actions full">
            <button type="submit" @disabled($saving)>{{ $saving ? 'Assigning…' : 'Assign Task' }}</button>
        </div>
    </form>
</x-filament-panels::page>
