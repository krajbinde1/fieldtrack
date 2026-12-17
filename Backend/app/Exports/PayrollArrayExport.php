<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class PayrollArrayExport implements FromArray, ShouldAutoSize, WithTitle
{
    /**
     * @param  list<list<string|int|null>>  $rows
     */
    public function __construct(private readonly array $rows, private readonly string $title) {}

    public function title(): string
    {
        return $this->title;
    }

    public function array(): array
    {
        return $this->rows;
    }
}
