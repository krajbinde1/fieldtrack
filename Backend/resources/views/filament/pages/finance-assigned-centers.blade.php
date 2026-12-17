<x-filament-panels::page>
    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <p class="text-sm text-gray-500 dark:text-gray-400">Centers assigned to your Finance Team login. Payment actions stay inside this list.</p>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-500 dark:text-gray-400">
                        <th class="py-2 pr-3">Center</th>
                        <th class="py-2 pr-3">Code</th>
                        <th class="py-2">Project</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->centers() as $center)
                        <tr class="border-t border-gray-100 dark:border-white/10">
                            <td class="py-2 pr-3">{{ $center->name }}</td>
                            <td class="py-2 pr-3">{{ $center->code ?: '—' }}</td>
                            <td class="py-2">{{ $center->scheme?->name ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td class="py-3 text-gray-500" colspan="3">No centers are assigned.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
