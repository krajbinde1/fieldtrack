<x-filament-panels::page>
    <div class="space-y-4">
        <p class="text-sm text-gray-500">
            These are requests only. Approving a request here does not delete the login, payroll, attendance, route history, or financial records.
            Retention of those records has to be confirmed by the organization before any record is removed.
        </p>
        {{ $this->table }}
    </div>
</x-filament-panels::page>
