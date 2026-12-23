<x-filament-panels::page>
    <div class="sn-admin-dash">
        <p class="sn-admin-welcome-meta">Center-wise attendance for today. Pending attendance is not counted as absent.</p>
        <div class="sn-admin-table-wrap">
            <table class="sn-admin-table">
                <thead>
                    <tr>
                        <th>Center Name</th>
                        <th>Present / Eligible</th>
                        <th>Present</th>
                        <th>Absent</th>
                        <th>Half Day</th>
                        <th>Leave</th>
                        <th>Pending</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->rows() as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['label'] }}</td>
                            <td>{{ $row['present'] }}</td>
                            <td>{{ $row['absent'] }}</td>
                            <td>{{ $row['half_day'] }}</td>
                            <td>{{ $row['leave'] }}</td>
                            <td>{{ $row['pending'] }}</td>
                            <td>
                                <button type="button" class="sn-admin-link" wire:click="openCenter({{ $row['id'] }})">Open Attendance</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="sn-admin-empty">No centers available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
