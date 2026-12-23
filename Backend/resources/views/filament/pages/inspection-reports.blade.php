<x-filament-panels::page>
    <div style="display:grid;gap:12px;">
        @forelse ($this->records() as $inspection)
            <div style="background:#fff;border:1px solid #E4E8EC;border-radius:16px;padding:16px;color:#18374D;">
                <strong>{{ $inspection->center?->name }}</strong>
                <p>{{ $inspection->reference_number }} · {{ $inspection->scope }}</p>
                <a href="{{ route('admin.inspection.pdf', $inspection) }}" target="_blank">Download consolidated PDF</a>
            </div>
        @empty
            <div style="background:#fff;border-radius:16px;padding:16px;">Not Inspected</div>
        @endforelse
    </div>
</x-filament-panels::page>
