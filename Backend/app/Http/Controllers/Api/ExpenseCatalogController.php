<?php

namespace App\Http\Controllers\Api;

use App\Enums\ExpenseClassification;
use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Models\ExpenseCategoryCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExpenseCatalogController extends Controller
{
    use RespondsWithJson;
    public function categories(Request $request): JsonResponse
    {
        $data = $request->validate([
            'classification' => ['required', Rule::enum(ExpenseClassification::class)],
        ]);

        $classification = ExpenseClassification::from($data['classification']);
        $rows = ExpenseCategoryCatalog::query()
            ->where('is_active', true)
            ->where('classification', $classification)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get(['code', 'label', 'classification']);

        return $this->ok('Categories loaded.', ['categories' => $rows]);
    }

    public function meta(): JsonResponse
    {
        return $this->ok('Expense meta loaded.', [
            'classifications' => ExpenseClassification::options(),
            'payment_types' => [
                'wallet' => 'Center Wallet / Petty Cash',
                'vendor_payment' => 'Vendor Payment',
            ],
            'legacy_payment_types' => [
                'reimbursement' => 'Reimbursement',
            ],
        ]);
    }
}