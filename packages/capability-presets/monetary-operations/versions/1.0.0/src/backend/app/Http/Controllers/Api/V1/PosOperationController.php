<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\IdempotencyConflict;
use App\Domain\Money\RecordPosOperation;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PosOperationController extends Controller
{
    public function store(Request $request, RecordPosOperation $operations): JsonResponse
    {
        abort_unless($request->user()?->can('pos.operate'), 403);
        $data = $request->validate([
            'operation_type' => ['required', 'in:sale,payment,refund'],
            'related_operation_id' => ['nullable', 'uuid'],
            'amount' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
        ]);
        $key = $request->header('Idempotency-Key');
        if (! is_string($key)) {
            return response()->json(['message' => 'Idempotency-Key is required.'], 422);
        }
        try {
            $operation = $operations->execute($key, $data);
        } catch (IdempotencyConflict $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json(['data' => [
            'id' => $operation->id,
            'operation_type' => $operation->operation_type,
            'related_operation_id' => $operation->related_operation_id,
            'amount' => (string) $operation->amount,
            'currency' => $operation->currency,
        ]], 201);
    }
}
