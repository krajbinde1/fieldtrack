<?php

namespace App\Services\Payroll;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PayrollException extends RuntimeException
{
    public function render(Request $request): JsonResponse|false
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return false;
        }

        return response()->json(['success' => false, 'message' => $this->getMessage()], 422);
    }
}
