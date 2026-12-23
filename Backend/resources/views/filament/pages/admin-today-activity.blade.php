<x-filament-panels::page>
    <div class="sn-admin-dash">
        <p class="sn-admin-welcome-meta">Center-wise activity recorded today.</p>
        <div class="sn-admin-table-wrap">
            <table class="sn-admin-table">
                <thead>
                    <tr>
                        <th>Center Name</th>
                        <th>Today's Activity</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->rows() as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['count'] }}</td>
                            <td>
                                <button type="button" class="sn-admin-link" wire:click="openCenter({{ $row['id'] }})">Open Team Activity</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="sn-admin-empty">No centers available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
