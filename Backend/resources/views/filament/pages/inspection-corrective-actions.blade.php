<x-filament-panels::page>
    <div style="display:grid;gap:12px;font-family:'Noto Sans Devanagari', Poppins, sans-serif;">
        @forelse ($this->records() as $action)
            <div style="background:#fff;border:1px solid #E4E8EC;border-radius:16px;padding:16px;color:#18374D;">
                <strong>{{ $action->inspection?->reference_number }}</strong>
                <p>{{ $action->observation_mr }}</p>
                <p>{{ $action->corrective_action_mr }}</p>
                <p>{{ $action->status }} · {{ $action->assignee?->name }} · {{ optional($action->due_date)?->format('d M Y') }}</p>
            </div>
        @empty
            <div style="background:#fff;border-radius:16px;padding:16px;">No corrective actions.</div>
        @endforelse
    </div>
</x-filament-panels::page>
