<x-filament-panels::page>
    <div class="space-y-6">
        <form wire:submit="saveIncome" class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            {{ $this->form }}
            <div class="md:col-span-2 xl:col-span-3">
                <x-filament::button type="submit">Save income</x-filament::button>
            </div>
        </form>
        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-800">
                <tr>
                    <th class="px-3 py-2 text-left">Date</th>
                    <th class="px-3 py-2 text-left">Category</th>
                    <th class="px-3 py-2 text-left">Reference</th>
                    <th class="px-3 py-2 text-right">Amount</th>
                    <th class="px-3 py-2 text-left">Status</th>
                    <th class="px-3 py-2 text-left">Documents</th>
                    <th class="px-3 py-2"></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($this->incomes() as $row)
                    <tr class="border-t border-gray-100 dark:border-gray-800">
                        <td class="px-3 py-2">{{ $row->income_date?->toDateString() }}</td>
                        <td class="px-3 py-2">{{ $row->category }}</td>
                        <td class="px-3 py-2">{{ $row->reference }}</td>
                        <td class="px-3 py-2 text-right">₹{{ number_format((float) $row->amount, 2) }}</td>
                        <td class="px-3 py-2">{{ $row->status?->label() }}</td>
                        <td class="px-3 py-2">
                            @php($documents = $row->publicDocuments())
                            @if ($documents === [])
                                <span class="text-gray-400">—</span>
                            @else
                                <div class="flex flex-col gap-1">
                                    @foreach ($documents as $document)
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span>{{ $document['original_name'] }}</span>
                                            <a class="text-primary-600 underline" href="{{ route('admin.center-income-documents.preview', [$row->id, $document['id']]) }}" target="_blank" rel="noopener">Preview</a>
                                            <a class="text-primary-600 underline" href="{{ route('admin.center-income-documents.download', [$row->id, $document['id']]) }}">Download</a>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-right">
                            @if ($row->status !== \App\Enums\CenterIncomeStatus::Cancelled)
                                <x-filament::button size="sm" color="danger" wire:click="cancelIncome({{ $row->id }})" wire:confirm="Cancel this income entry?">Cancel</x-filament::button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-3 py-6 text-center text-gray-500">No income entries yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
