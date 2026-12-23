<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-note">Asset reports follow assigned-centre permissions. Condition and allocation remain separate dimensions.</div>
        <form class="ops-form">
            <div><label>Report</label><select wire:model.live="report">@foreach ($data['reports'] ?? [] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
        </form>
        <div class="ops-actions">
            <button type="button" wire:click="exportExcel">Excel export</button>
            <button type="button" wire:click="exportPdf">PDF export</button>
        </div>
        <table class="ops-table">
            @foreach ($data['rows'] ?? [] as $row)
                <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @endforeach
        </table>
    </div>
</x-filament-panels::page>
