<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CenterWallet;
use App\Models\CenterWalletFundReturn;
use App\Models\CenterWalletFundTransfer;
use App\Models\CenterWalletReversal;
use App\Models\CenterWalletTransaction;
use App\Services\Wallets\WalletLedgerExporter;
use App\Services\Wallets\WalletService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CenterWalletController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly WalletLedgerExporter $exporter,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $centerId = $request->filled('center_id') ? $request->integer('center_id') : null;

        return $this->ok('Wallet summary loaded.', $this->wallets->dashboard($request->user(), $centerId));
    }

    public function index(Request $request): JsonResponse
    {
        $dashboard = $this->wallets->dashboard(
            $request->user(),
            $request->filled('center_id') ? $request->integer('center_id') : null,
        );
        $rows = $dashboard['centers'];
        if ($request->filled('scheme_id')) {
            $schemeId = $request->integer('scheme_id');
            $rows = array_values(array_filter($rows, fn (array $row): bool => (int) ($row['scheme_id'] ?? 0) === $schemeId));
        }
        if ($request->filled('from') || $request->filled('to')) {
            $from = $request->input('from');
            $to = $request->input('to');
            $rows = array_values(array_filter($rows, function (array $row) use ($from, $to): bool {
                $date = $row['last_transaction_date'];
                if ($date === null) {
                    return false;
                }

                return ($from === null || $date >= $from) && ($to === null || $date <= $to);
            }));
        }

        return $this->ok('Center wallets loaded.', [
            'summary' => collect($dashboard)->except(['centers', 'recent_transactions', 'center'])->all(),
            'wallets' => $rows,
        ]);
    }

    public function show(Request $request, int $center): JsonResponse
    {
        $this->wallets->assertCenter($request->user(), $center);
        $wallet = $this->wallets->ensureForCenter($center);

        return $this->ok('Center wallet loaded.', $this->wallets->summary($wallet) + [
            'recent_transactions' => $this->wallets->recentTransactions($center),
        ]);
    }

    public function balance(Request $request): JsonResponse
    {
        $centerId = $request->filled('center_id') ? $request->integer('center_id') : null;

        return $this->ok('Wallet balance loaded.', $this->wallets->balanceForSubmission($request->user(), $centerId));
    }

    public function transactions(Request $request, int $center): JsonResponse
    {
        $ledger = $this->ledgerPayload($request, $center);
        unset($ledger['all_rows']);

        return $this->ok('Wallet transactions loaded.', $ledger);
    }

    public function transaction(Request $request, int $center, CenterWalletTransaction $transaction): JsonResponse
    {
        abort_unless((int) $transaction->center_id === $center, 404);

        return $this->ok('Transaction loaded.', $this->wallets->presentTransaction($request->user(), $transaction));
    }

    public function ledger(Request $request, int $center): JsonResponse
    {
        $ledger = $this->ledgerPayload($request, $center);
        unset($ledger['all_rows']);

        return $this->ok('Wallet ledger loaded.', $ledger);
    }

    public function ledgerPdf(Request $request, int $center)
    {
        return $this->exporter->pdf($this->exportLedger($request, $center));
    }

    public function ledgerExcel(Request $request, int $center)
    {
        return $this->exporter->excel($this->exportLedger($request, $center));
    }

    public function storeTransfer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'center_id' => ['required', 'integer'],
            'amount' => ['required'],
            'payment_date' => ['required', 'date'],
            'payment_mode' => ['required', 'string'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ]);
        $transfer = $this->wallets->addFunds($request->user(), $data, $request->file('attachment'));

        return $this->ok('Funds added to the center wallet.', $this->presentTransfer($transfer), 201);
    }

    public function transfers(Request $request): JsonResponse
    {
        $rows = CenterWalletFundTransfer::query()
            ->with(['center.scheme', 'centerManager', 'transaction'])
            ->whereIn('center_id', $this->centerIds($request))
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(fn (CenterWalletFundTransfer $transfer): array => $this->presentTransfer($transfer));

        return $this->ok('Fund transfers loaded.', $rows);
    }

    public function storeReturn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'center_id' => ['required', 'integer'],
            'amount' => ['required'],
            'return_date' => ['required', 'date'],
            'payment_mode' => ['required', 'string'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ]);
        $return = $this->wallets->requestFundReturn($request->user(), $data, $request->file('attachment'));

        return $this->ok('Fund return submitted.', $this->presentReturn($return), 201);
    }

    public function returns(Request $request): JsonResponse
    {
        $rows = CenterWalletFundReturn::query()
            ->with(['center.scheme', 'requestedBy'])
            ->whereIn('center_id', $this->centerIds($request))
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(fn (CenterWalletFundReturn $return): array => $this->presentReturn($return));

        return $this->ok('Fund returns loaded.', $rows);
    }

    public function confirmReturn(Request $request, CenterWalletFundReturn $fundReturn): JsonResponse
    {
        $return = $this->wallets->confirmFundReturn($request->user(), $fundReturn);

        return $this->ok('Fund return confirmed.', $this->presentReturn($return));
    }

    public function rejectReturn(Request $request, CenterWalletFundReturn $fundReturn): JsonResponse
    {
        $data = $request->validate(['remarks' => ['required', 'string', 'max:1000']]);

        return $this->ok('Fund return rejected.', $this->presentReturn(
            $this->wallets->rejectFundReturn($request->user(), $fundReturn, $data['remarks']),
        ));
    }

    public function storeReversal(Request $request): JsonResponse
    {
        $data = $request->validate([
            'transaction_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        return $this->ok('Reversal requested.', $this->wallets->requestReversal($request->user(), $data), 201);
    }

    public function authorizeReversal(Request $request, CenterWalletReversal $reversal): JsonResponse
    {
        return $this->ok('Reversal authorized.', $this->wallets->authorizeReversal($request->user(), $reversal));
    }

    public function executeReversal(Request $request, CenterWalletReversal $reversal): JsonResponse
    {
        return $this->ok('Reversal posted.', $this->wallets->executeReversal($request->user(), $reversal));
    }

    public function storeAdjustment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'center_id' => ['required', 'integer'],
            'entry_type' => ['required', 'in:credit,debit'],
            'amount' => ['required'],
            'transaction_date' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        return $this->ok('Adjustment requested.', $this->wallets->requestAdjustment($request->user(), $data), 201);
    }

    public function authorizeAdjustment(Request $request, CenterWalletReversal $adjustment): JsonResponse
    {
        return $this->ok('Adjustment authorized.', $this->wallets->authorizeAdjustment($request->user(), $adjustment));
    }

    public function executeAdjustment(Request $request, CenterWalletReversal $adjustment): JsonResponse
    {
        return $this->ok('Adjustment posted.', $this->wallets->executeAdjustment($request->user(), $adjustment));
    }

    public function threshold(Request $request, int $center): JsonResponse
    {
        $data = $request->validate(['low_balance_threshold' => ['required']]);
        $wallet = $this->wallets->setThreshold($request->user(), $center, $data['low_balance_threshold']);

        return $this->ok('Low balance threshold updated.', $this->wallets->summary($wallet));
    }

    public function attachment(Request $request, string $kind, int $id): StreamedResponse
    {
        $record = match ($kind) {
            'transfer' => CenterWalletFundTransfer::query()->findOrFail($id),
            'return' => CenterWalletFundReturn::query()->findOrFail($id),
            default => abort(404),
        };
        $this->wallets->assertCenter($request->user(), (int) $record->center_id);
        abort_unless(filled($record->attachment_path), 404);

        return Storage::disk($record->attachment_disk ?: 'local')->response(
            $record->attachment_path,
            $record->attachment_name ?: 'attachment',
        );
    }

    public function printLedger(Request $request, int $center)
    {
        return $this->exporter->print($this->exportLedger($request, $center));
    }

    /**
     * @return array<string, mixed>
     */
    private function ledgerPayload(Request $request, int $center): array
    {
        return $this->wallets->ledger($request->user(), $center, $request->only([
            'financial_year', 'from', 'to', 'transaction_type', 'entry_type', 'reference', 'page', 'per_page',
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function exportLedger(Request $request, int $center): array
    {
        $ledger = $this->wallets->ledger($request->user(), $center, $request->only([
            'financial_year', 'from', 'to', 'transaction_type', 'entry_type', 'reference',
        ]) + ['paginate' => false]);
        unset($ledger['all_rows']);
        $summary = $this->wallets->summary($this->wallets->ensureForCenter($center));
        $ledger['available_balance'] = $summary['available_balance'];

        return $ledger;
    }

    /**
     * @return list<int>
     */
    private function centerIds(Request $request): array
    {
        $ids = $this->wallets->visibleQuery($request->user())->pluck('center_id')->map(fn ($id): int => (int) $id)->all();

        return $ids === [] ? [-1] : $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTransfer(CenterWalletFundTransfer $transfer): array
    {
        $transfer->loadMissing(['center.scheme', 'centerManager', 'transaction']);

        return [
            'id' => $transfer->id,
            'center_id' => $transfer->center_id,
            'center_name' => $transfer->center?->name,
            'project_name' => $transfer->center?->scheme?->name,
            'center_manager_name' => $transfer->centerManager?->name,
            'amount' => Money::decimal($transfer->amount),
            'payment_date' => $transfer->payment_date?->toDateString(),
            'payment_mode' => $transfer->payment_mode,
            'payment_reference' => $transfer->payment_reference,
            'remarks' => $transfer->remarks,
            'status' => $transfer->status,
            'transaction_number' => $transfer->transaction?->transaction_number,
            'has_attachment' => filled($transfer->attachment_path),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentReturn(CenterWalletFundReturn $return): array
    {
        $return->loadMissing(['center.scheme', 'requestedBy', 'transaction']);

        return [
            'id' => $return->id,
            'center_id' => $return->center_id,
            'center_name' => $return->center?->name,
            'project_name' => $return->center?->scheme?->name,
            'amount' => Money::decimal($return->amount),
            'return_date' => $return->return_date?->toDateString(),
            'payment_mode' => $return->payment_mode,
            'payment_reference' => $return->payment_reference,
            'remarks' => $return->remarks,
            'status' => $return->status,
            'requested_by' => $return->requestedBy?->name,
            'confirmed_at' => $return->confirmed_at?->toDateTimeString(),
            'transaction_number' => $return->transaction?->transaction_number,
            'has_attachment' => filled($return->attachment_path),
        ];
    }

    private function ok(string $message, mixed $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }
}
