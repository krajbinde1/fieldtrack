<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpenseItemAttachment;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\Expenses\ExpenseReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseApprovalController extends Controller
{
    public function __construct(
        private readonly ExpenseClaimService $expenses,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $status = (string) $request->query('status', 'pending');
        $counts = $this->expenses->tabCounts($user);
        $query = $this->expenses->tabQuery($user, $status);

        // A selected center must not hide a claim that is already waiting for this approver.
        if ($status !== 'pending' && $request->filled('center_id')) {
            $query->where('center_id', (int) $request->query('center_id'));
        }
        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->query('employee_id'));
        }
        if ($request->filled('type')) {
            $query->whereHas('items', fn ($items) => $items->where('type', $request->query('type')));
        }
        if ($request->filled('from')) {
            $query->whereHas('items', fn ($items) => $items->whereDate('expense_date', '>=', $request->query('from')));
        }
        if ($request->filled('to')) {
            $query->whereHas('items', fn ($items) => $items->whereDate('expense_date', '<=', $request->query('to')));
        }
        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->query('payment_status'));
        }

        $claims = $query
            ->with($this->expenses->relations())
            ->latest('id')
            ->get()
            ->map(fn (ExpenseClaim $claim): array => $this->expenses->present($claim))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Expenses loaded.',
            'pending_count' => $counts['pending'],
            'counts' => $counts,
            'data' => $claims,
        ]);
    }

    public function attachment(Request $request, ExpenseClaim $expenseClaim, ExpenseItem $item, ExpenseItemAttachment $attachment): StreamedResponse
    {
        $this->expenses->assertCanView($request->user(), $expenseClaim);
        abort_unless((int) $item->expense_claim_id === (int) $expenseClaim->id, 404);
        abort_unless((int) $attachment->expense_item_id === (int) $item->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->response(
            $attachment->path,
            $attachment->original_name ?: 'attachment',
            ['Content-Type' => $attachment->mime ?: 'application/octet-stream'],
        );
    }

    public function receipt(Request $request, ExpenseClaim $expenseClaim, ExpenseItem $item): StreamedResponse
    {
        $this->expenses->assertCanView($request->user(), $expenseClaim);
        abort_unless((int) $item->expense_claim_id === (int) $expenseClaim->id && $item->hasReceipt(), 404);

        return Storage::disk($item->receipt_disk)->response(
            $item->receipt_path,
            $item->receipt_original_name ?: 'receipt',
            ['Content-Type' => $item->receipt_mime ?: 'application/octet-stream'],
        );
    }

    public function show(Request $request, ExpenseClaim $expenseClaim): JsonResponse
    {
        $this->expenses->assertCanView($request->user(), $expenseClaim);

        return response()->json([
            'success' => true,
            'data' => $this->expenses->present($expenseClaim->load($this->expenses->relations())),
        ]);
    }

    public function remind(Request $request, ExpenseClaim $expenseClaim): JsonResponse
    {
        $result = app(ExpenseReminderService::class)->send($request->user(), $expenseClaim);

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'delivered' => $result['delivered'],
            'failed' => $result['failed'],
            'data' => $result['claim'],
        ]);
    }

    public function approve(Request $request, ExpenseClaim $expenseClaim): JsonResponse
    {
        $claim = $this->expenses->approve(
            $request->user(),
            $expenseClaim,
            $request->input('remarks'),
            $request->boolean('confirm_wallet_payment'),
            $request->exists('content_revision') ? $request->integer('content_revision') : null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Expense approved.',
            'data' => $this->expenses->present($claim),
        ]);
    }

    public function reject(Request $request, ExpenseClaim $expenseClaim): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['required', 'string', 'max:1000'],
        ]);
        $user = $request->user();
        $paymentStage = $expenseClaim->pendingApprovalLevel() === null
            && in_array($expenseClaim->status?->value, ['approved', 'pending_final', 'rejected'], true);
        $claim = $this->expenses->canExecutePayment($user) && ($this->expenses->canRejectPendingPayment($user, $expenseClaim) || $paymentStage)
            ? $this->expenses->rejectPendingPayment($user, $expenseClaim, $data['remarks'])
            : $this->expenses->reject($user, $expenseClaim, $data['remarks']);

        return response()->json([
            'success' => true,
            'message' => 'Expense rejected.',
            'data' => $this->expenses->present($claim),
        ]);
    }

    public function pay(Request $request, ExpenseClaim $expenseClaim): JsonResponse
    {
        $requested = strtolower(trim((string) $request->input('completion_method', '')));
        $wallet = $requested === 'wallet'
            || ($requested === '' && $expenseClaim->usesCenterWallet());
        $data = $request->validate([
            'completion_method' => ['nullable', 'string', 'in:vendor_payment,wallet,vendor,center_wallet,wallet_payment,direct_vendor,direct_payment'],
            'amount' => [$wallet ? 'nullable' : 'required', 'numeric', 'min:0.01'],
            'payment_mode' => [$wallet ? 'nullable' : 'required', 'string', 'in:cash,upi,bank_transfer,cheque'],
            'reference_number' => ['nullable', 'string', 'max:120', 'required_if:payment_mode,upi,bank_transfer,cheque'],
            'paid_on' => [$wallet ? 'nullable' : 'required', 'date'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'confirm_settlement' => [$wallet ? 'accepted' : 'nullable'],
        ]);
        if ($wallet) {
            $data['amount'] = $data['amount'] ?? $expenseClaim->total_amount;
            $data['paid_on'] = $data['paid_on'] ?? now()->toDateString();
            $data['completion_method'] = 'wallet';
        } elseif ($requested !== '') {
            $data['completion_method'] = 'vendor_payment';
        }
        $claim = $this->expenses->markPaid($request->user(), $expenseClaim, $data, $request->file('attachment'));

        return response()->json([
            'success' => true,
            'message' => $wallet ? 'Expense settled with the center wallet.' : 'Expense paid directly to the vendor.',
            'data' => $this->expenses->present($claim),
        ]);
    }
}
