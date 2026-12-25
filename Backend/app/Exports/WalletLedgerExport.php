<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class WalletLedgerExport implements FromArray, ShouldAutoSize, WithTitle
{
    /**
     * @param  array<string, mixed>  $ledger
     */
    public function __construct(private readonly array $ledger) {}

    public function title(): string
    {
        return 'Wallet Ledger';
    }

    /**
     * @return list<list<string|int|null>>
     */
    public function array(): array
    {
        $rows = [
            [config('brand.product_name')],
            ['Project', (string) ($this->ledger['project_name'] ?? '')],
            ['Center', (string) ($this->ledger['center_name'] ?? '')],
            ['Center Code', (string) ($this->ledger['center_code'] ?? '')],
            ['Center Manager', (string) ($this->ledger['center_manager_name'] ?? '')],
            ['Period', ($this->ledger['from_date'] ?? '').' to '.($this->ledger['to_date'] ?? '')],
            ['Opening Balance', (string) $this->ledger['opening_balance']],
            ['Total Credit', (string) $this->ledger['total_credit']],
            ['Total Debit', (string) $this->ledger['total_debit']],
            ['Closing Balance', (string) $this->ledger['closing_balance']],
            [],
            ['Claim', 'Center', 'Expense Type', 'Category', 'Date', 'Description', 'Credit Amount (₹)', 'Debit Amount (₹)', 'Running Balance (₹)', 'Transaction ID', 'Posting Date'],
        ];

        foreach ($this->ledger['rows'] as $row) {
            if (! is_array($row) || ($row['transaction_type'] ?? '') === 'opening_balance') {
                continue;
            }
            $rows[] = [
                $row['claim'] ?? '',
                $row['center'] ?? '',
                $row['expense_type'] ?? '',
                $row['category'] ?? '',
                $row['display_date'] ?? '',
                $row['description'] ?? '',
                $row['credit'] ?? '',
                $row['debit'] ?? '',
                $row['running_balance'] ?? '',
                $row['transaction_number'] ?? '',
                $row['posting_date'] ?? '',
            ];
        }

        $rows[] = [];
        $rows[] = ['', '', '', '', '', 'Closing Balance', (string) $this->ledger['total_credit'], (string) $this->ledger['total_debit'], (string) $this->ledger['closing_balance']];

        return $rows;
    }
}
