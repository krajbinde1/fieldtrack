<div class="sn-fin-table-wrap">
    <table class="sn-fin-table">
        <thead>
            <tr>
                @foreach ($data['columns'] as $index => $column)
                    <th @class(['is-money' => in_array($index, $moneyColumns, true)])>{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($data['rows'] as $row)
                <tr>
                    @foreach ($row as $index => $cell)
                        <td @class([
                            'is-money' => in_array($index, $moneyColumns, true),
                            'is-wrap' => in_array($index, $wrapColumns, true),
                        ])>
                            @if ($statusIndex === $index)
                                <span @class([
                                    'sn-fin-badge',
                                    'is-paid' => $cell === 'Paid',
                                    'is-pending' => $cell === 'Pending Payment' || $cell === 'Unpaid',
                                    'is-wallet' => $cell === 'Settled via Wallet',
                                    'is-rejected' => $cell === 'Rejected',
                                ])>{{ $cell }}</span>
                            @elseif ($viewIndex === $index && $cell !== '')
                                <a href="{{ \App\Filament\Resources\ExpenseClaims\ExpenseClaimResource::getUrl('view', ['record' => $cell]) }}">View Expense Details</a>
                            @elseif ($index === 0 && ! empty($data['claim_ids'][$loop->parent->index]))
                                <a href="{{ \App\Filament\Resources\ExpenseClaims\ExpenseClaimResource::getUrl('view', ['record' => $data['claim_ids'][$loop->parent->index]]) }}">{{ $cell }}</a>
                            @else
                                {{ $cell }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ max(count($data['columns']), 1) }}" class="sn-fin-empty">No rows for the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
        @if (! empty($data['totals']))
            <tfoot>
                <tr>
                    @foreach ($data['totals'] as $index => $cell)
                        <td @class(['is-money' => in_array($index, $moneyColumns, true)])>{{ $cell }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
</div>
