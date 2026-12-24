<?php

namespace App\Services\Wallets;

use App\Exports\WalletLedgerExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class WalletLedgerExporter
{
    /**
     * @param  array<string, mixed>  $ledger
     */
    public function pdf(array $ledger): Response
    {
        $pdf = Pdf::loadView('wallets.ledger', ['ledger' => $ledger, 'print' => false])->setPaper('a4', 'landscape');
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text(720, 560, 'Page {PAGE_NUM} of {PAGE_COUNT}', null, 9, [0.2, 0.2, 0.2]);

        $filename = $this->filename($ledger, 'pdf');

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * @param  array<string, mixed>  $ledger
     */
    public function excel(array $ledger): BinaryFileResponse
    {
        return Excel::download(new WalletLedgerExport($ledger), $this->filename($ledger, 'xlsx'));
    }

    /**
     * @param  array<string, mixed>  $ledger
     */
    public function print(array $ledger): \Illuminate\Contracts\View\View
    {
        return view('wallets.ledger', ['ledger' => $ledger, 'print' => true]);
    }

    /**
     * @param  array<string, mixed>  $ledger
     */
    private function filename(array $ledger, string $extension): string
    {
        $code = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($ledger['center_code'] ?? 'center')) ?: 'center';

        return 'wallet-ledger-'.$code.'-'.($ledger['from_date'] ?? 'from').'-'.($ledger['to_date'] ?? 'to').'.'.$extension;
    }
}
