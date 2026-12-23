<x-filament-panels::page>
    <div style="display:grid;gap:12px;">
        @forelse ($this->records() as $inspection)
            <div style="background:#fff;border:1px solid #E4E8EC;border-radius:16px;padding:16px;color:#18374D;">
                <strong>{{ $inspection->reference_number }}</strong>
                <p>{{ $inspection->center?->name }} · Checklist {{ $inspection->checklist_code }} · {{ $inspection->scope }} · {{ $inspection->status }}</p>
                <p>{{ $inspection->inspector?->name }} · {{ optional($inspection->started_at)?->format('d M Y H:i') }}</p>
            </div>
        @empty
            <div style="background:#fff;border-radius:16px;padding:16px;">Not Inspected</div>
        @endforelse
    </div>
</x-filament-panels::page>
