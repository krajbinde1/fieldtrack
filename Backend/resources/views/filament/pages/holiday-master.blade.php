<x-filament-panels::page>
    <div class="sn-payroll-body">
        <p class="sn-payroll-note">Every Sunday is a paid weekly holiday. Government holidays saved here are paid holidays and do not require attendance punches. A Sunday that is also a government holiday is counted once. Center Managers do not configure holidays.</p>
        @if($error)
            <div class="sn-payroll-alert is-error" role="alert">{{ $error }}</div>
        @endif
        <section class="sn-payroll-card">
            <h2 class="sn-payroll-card-title">Add government or scoped holiday</h2>
            <div class="sn-payroll-form-grid">
                <label class="sn-payroll-field">Holiday
                    <input wire:model="name" class="sn-payroll-control">
                </label>
                <label class="sn-payroll-field">Date
                    <input type="date" wire:model="holidayDate" class="sn-payroll-control">
                </label>
                <label class="sn-payroll-field">Scope
                    <select wire:model.live="scope" class="sn-payroll-control">
                        <option value="organization">Organization</option>
                        <option value="state">State</option>
                        <option value="project">Project</option>
                        <option value="center">Center</option>
                    </select>
                </label>
                @if($scope === 'state')
                    <label class="sn-payroll-field">State
                        <input wire:model="state" class="sn-payroll-control">
                    </label>
                @endif
                @if($scope === 'project')
                    <label class="sn-payroll-field">Project
                        <select wire:model="schemeId" class="sn-payroll-control">
                            <option value="">Select</option>
                            @foreach($this->schemes() as $scheme)
                                <option value="{{ $scheme->id }}">{{ $scheme->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if($scope === 'center')
                    <label class="sn-payroll-field">Center
                        <select wire:model="centerId" class="sn-payroll-control">
                            <option value="">Select</option>
                            @foreach($this->centers() as $center)
                                <option value="{{ $center->id }}">{{ $center->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label class="sn-payroll-field is-check">
                    <input type="checkbox" wire:model="isPaid"> Paid holiday
                </label>
            </div>
            <div class="sn-payroll-actions sn-payroll-actions--toolbar">
                <button type="button" wire:click="save" class="sn-payroll-btn is-primary">Save holiday</button>
            </div>
        </section>
        <ul class="sn-payroll-simple-list">
            @forelse($this->holidays() as $holiday)
                <li>{{ $holiday->holiday_date->toDateString() }} · {{ $holiday->name }} · {{ $holiday->scope }} · {{ $holiday->is_paid ? 'Paid' : 'Unpaid' }}</li>
            @empty
                <li>No central holidays have been saved yet. Sundays remain paid weekly holidays.</li>
            @endforelse
        </ul>
    </div>
</x-filament-panels::page>
