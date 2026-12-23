<x-filament-panels::page>
    <div style="display:grid;gap:12px;font-family:'Noto Sans Devanagari', Poppins, sans-serif;">
        @forelse ($this->records() as $action)
            <div style="background:#fff;border:1px solid #E4E8EC;border-radius:16px;padding:16px;color:#18374D;">
                <strong>{{ $action->inspection?->reference_number }}</strong>
                <p>{{ $action->observation_mr }}</p>
                <p>{{ $action->corrective_action_mr }}</p>
                <p>{{ $action->status }} · {{ $action->assignee?->name }} · {{ optional($action->due_date)?->format('d M Y') }}</p>
                @if (auth()->user()?->isCenterManager() && $action->status !== 'resolved')
                    <form method="post" action="{{ route('admin.inspection.rectify', $action) }}">
                        @csrf
                        <textarea name="remarks_mr" placeholder="Rectification remarks"></textarea>
                        <button type="submit">Submit Rectification Evidence</button>
                    </form>
                @endif
                @if (app(\App\Services\Inspection\InspectionAccessService::class)->canReviewCorrectiveAction(auth()->user()) && $action->status !== 'resolved')
                    <form method="post" action="{{ route('admin.inspection.review', $action) }}" style="display:inline;">
                        @csrf
                        <input type="hidden" name="result" value="resolved">
                        <button type="submit">Resolve</button>
                    </form>
                    <form method="post" action="{{ route('admin.inspection.review', $action) }}" style="display:inline;">
                        @csrf
                        <input type="hidden" name="result" value="reopened">
                        <button type="submit">Reopen</button>
                    </form>
                @endif
            </div>
        @empty
            <div style="background:#fff;border-radius:16px;padding:16px;">No corrective actions.</div>
        @endforelse
    </div>
</x-filament-panels::page>
