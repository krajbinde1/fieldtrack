<x-filament-panels::page>
    @php($report = $this->reportData())
    <div class="mb-4 grid gap-3 rounded-xl bg-white p-4 md:grid-cols-4">
        <label class="text-sm">Report
            <select wire:model.live="report" class="mt-1 w-full rounded-lg border-gray-300">
                @foreach($this->reportTypes() as $id => $label)
                    <option value="{{ $id }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">Center
            <select wire:model.live="centerId" class="mt-1 w-full rounded-lg border-gray-300">
                <option value="">All authorized centers</option>
                @foreach($this->centers() as $center)
                    <option value="{{ $center->id }}">{{ $center->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">Employee
            <select wire:model.live="employeeId" class="mt-1 w-full rounded-lg border-gray-300">
                <option value="">All employees</option>
                @foreach($this->employees() as $employee)
                    <option value="{{ $employee->id }}">{{ $employee->full_name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">Status
            <input wire:model.live="status" placeholder="Status or payment mode" class="mt-1 w-full rounded-lg border-gray-300">
        </label>
        <label class="text-sm">Month <input type="number" min="1" max="12" wire:model.live="month" class="mt-1 w-full rounded-lg border-gray-300"></label>
        <label class="text-sm">Year <input type="number" wire:model.live="year" class="mt-1 w-full rounded-lg border-gray-300"></label>
        <label class="text-sm">From <input type="date" wire:model.live="dateFrom" class="mt-1 w-full rounded-lg border-gray-300"></label>
        <label class="text-sm">To <input type="date" wire:model.live="dateTo" class="mt-1 w-full rounded-lg border-gray-300"></label>
    </div>

    @if($error)
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
    @endif
    @if($report['note'] !== '')
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $report['note'] }}</p>
    @endif

    <div class="mb-4 flex flex-wrap gap-2">
        <a class="rounded bg-gray-100 px-3 py-2 text-sm" href="{{ $this->exportUrl('pdf') }}">PDF</a>
        <a class="rounded bg-gray-100 px-3 py-2 text-sm" href="{{ $this->exportUrl('xlsx') }}">Excel</a>
    </div>

    <div class="overflow-x-auto rounded-xl bg-white p-4">
        <table class="w-full text-sm">
            <thead>
                <tr>
                    @foreach($report['columns'] as $column)
                        <th class="border-b px-2 py-2 text-left">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($report['rows'] as $row)
                    <tr>
                        @foreach($row as $cell)
                            <td class="border-b px-2 py-2">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td class="px-2 py-3 text-gray-500" colspan="{{ max(count($report['columns']), 1) }}">No rows for these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($report['totals'] !== [])
            <div class="mt-4 flex flex-wrap gap-4 text-sm font-semibold">
                @foreach($report['totals'] as $label => $value)
                    <span>{{ $label }}: {{ $value }}</span>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
