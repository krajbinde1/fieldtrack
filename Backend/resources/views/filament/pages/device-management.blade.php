<x-filament-panels::page>
    <div class="space-y-4">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Each Director, Project Manager, Center Coordinator, Center Manager, QA Team, Finance Team, and Employee mobile login is listed here, including registered and unregistered devices.
            Use Reset Device when a user needs to change phones. Admin web login is not device-locked.
        </p>
        {{ $this->table }}
    </div>
</x-filament-panels::page>
