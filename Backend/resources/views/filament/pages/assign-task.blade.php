<x-filament-panels::page>
    <form wire:submit="save" class="ft-assign">
        <label>
            <span>Task Title</span>
            <input type="text" wire:model="titleText" maxlength="160" required>
        </label>
        @error('title') <p class="ft-assign-error">{{ $message }}</p> @enderror

        <label>
            <span>Description</span>
            <textarea wire:model="description" rows="4" maxlength="2000"></textarea>
        </label>
        @error('description') <p class="ft-assign-error">{{ $message }}</p> @enderror

        <label>
            <span>Center</span>
            <select wire:model.live="centerId" required>
                <option value="">Select a center</option>
                @foreach ($this->centerOptions() as $center)
                    <option value="{{ $center['id'] }}">{{ $center['name'] }}</option>
                @endforeach
            </select>
        </label>
        @error('center_id') <p class="ft-assign-error">{{ $message }}</p> @enderror

        <label>
            <span>Assigned To</span>
            <select wire:model="assigneeId" required @disabled($centerId === null)>
                <option value="">Select {{ strtolower($this->assigneeLabel()) }}</option>
                @foreach ($this->assigneeOptions() as $person)
                    <option value="{{ $person['id'] }}">{{ $person['name'] }}</option>
                @endforeach
            </select>
        </label>
        @error('assignee_user_id') <p class="ft-assign-error">{{ $message }}</p> @enderror

        <label>
            <span>Due Date</span>
            <input type="date" wire:model="dueDate" required>
        </label>
        @error('due_date') <p class="ft-assign-error">{{ $message }}</p> @enderror

        <fieldset>
            <legend>Priority</legend>
            <label class="ft-assign-choice"><input type="radio" wire:model="priority" value="normal"> Normal</label>
            <label class="ft-assign-choice"><input type="radio" wire:model="priority" value="high"> High</label>
        </fieldset>
        @error('priority') <p class="ft-assign-error">{{ $message }}</p> @enderror

        <p class="ft-assign-note">Assigned by you on today's date. The assignee is notified when the task is created.</p>
        <button type="submit">Assign Task</button>
    </form>

    <style>
        .ft-assign { display: flex; flex-direction: column; gap: 0.7rem; max-width: 36rem; background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 1rem; }
        .ft-assign label, .ft-assign fieldset { display: flex; flex-direction: column; gap: 0.3rem; font-size: 0.78rem; font-weight: 800; color: #475569; }
        .ft-assign input[type="text"], .ft-assign input[type="date"], .ft-assign textarea, .ft-assign select {
            width: 100%; border: 1px solid #cbd5e1; border-radius: 10px; padding: 0.55rem 0.7rem; font-size: 0.92rem; font-weight: 600; color: #0f172a; background: #fff;
        }
        .ft-assign fieldset { border: 0; padding: 0; margin: 0; }
        .ft-assign-choice { flex-direction: row; align-items: center; gap: 0.4rem; font-size: 0.9rem; color: #0f172a; }
        .ft-assign button[type="submit"] { border: 0; border-radius: 999px; background: #0f766e; color: #fff; font-weight: 800; padding: 0.65rem 1rem; cursor: pointer; width: fit-content; }
        .ft-assign-error { margin: -0.35rem 0 0; color: #b91c1c; font-size: 0.8rem; font-weight: 700; }
        .ft-assign-note { margin: 0; color: #64748b; font-size: 0.8rem; }
    </style>
</x-filament-panels::page>
