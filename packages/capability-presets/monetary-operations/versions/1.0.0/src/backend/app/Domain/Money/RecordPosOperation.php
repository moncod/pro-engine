<?php

namespace App\Domain\Money;

use App\Models\PosOperation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class RecordPosOperation
{
    /**
     * @param  array{operation_type: string, related_operation_id?: string|null, amount: string, currency: string}  $payload
     */
    public function execute(string $idempotencyKey, array $payload): PosOperation
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/', $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('The idempotency key is invalid.');
        }

        $normalized = $this->normalize($payload);
        $requestHash = hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return DB::transaction(function () use ($idempotencyKey, $normalized, $requestHash): PosOperation {
            DB::table('pos_idempotency_records')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'operation_name' => 'record_pos_operation',
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            /** @var object{id: string, request_hash: string, result_id: ?string}|null $record */
            $record = DB::table('pos_idempotency_records')
                ->where('operation_name', 'record_pos_operation')
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                throw new \LogicException('The idempotency record could not be acquired.');
            }
            if (! hash_equals($record->request_hash, $requestHash)) {
                throw new IdempotencyConflict;
            }
            if ($record->result_id !== null) {
                return PosOperation::query()->findOrFail($record->result_id);
            }

            $related = $this->lockRelatedOperation($normalized);
            $operation = PosOperation::query()->create([
                'operation_type' => $normalized['operation_type'],
                'related_operation_id' => $related?->id,
                'currency' => $normalized['currency'],
                'amount' => $normalized['amount'],
            ]);

            DB::table('pos_idempotency_records')->where('id', $record->id)->update([
                'result_id' => $operation->id,
                'updated_at' => now(),
            ]);

            return $operation;
        }, 3);
    }

    /**
     * @param  array{operation_type: string, related_operation_id?: string|null, amount: string, currency: string}  $payload
     * @return array{operation_type: string, related_operation_id: ?string, amount: string, currency: string}
     */
    private function normalize(array $payload): array
    {
        $type = $payload['operation_type'];
        if (! in_array($type, ['sale', 'payment', 'refund'], true)) {
            throw new InvalidArgumentException('The POS operation type is invalid.');
        }
        $relatedId = $payload['related_operation_id'] ?? null;
        if (($type === 'sale' && $relatedId !== null) || ($type !== 'sale' && (! is_string($relatedId) || ! Str::isUuid($relatedId)))) {
            throw new InvalidArgumentException('The related POS operation is invalid.');
        }
        $money = ExactMoney::of($payload['amount'], $payload['currency'], 2, 'half_up');
        if (str_starts_with($money->decimal(), '-') || $money->decimal() === '0.00') {
            throw new InvalidArgumentException('The POS amount must be greater than zero.');
        }

        return [
            'operation_type' => $type,
            'related_operation_id' => $relatedId,
            'amount' => $money->decimal(),
            'currency' => $money->currency,
        ];
    }

    /** @param array{operation_type: string, related_operation_id: ?string, amount: string, currency: string} $payload */
    private function lockRelatedOperation(array $payload): ?PosOperation
    {
        if ($payload['related_operation_id'] === null) {
            return null;
        }

        $related = PosOperation::query()->lockForUpdate()->findOrFail($payload['related_operation_id']);
        if ($related->operation_type !== 'sale' || $related->currency !== $payload['currency']) {
            throw new InvalidArgumentException('Payments and refunds must reference a sale in the same currency.');
        }

        $posted = PosOperation::query()
            ->where('related_operation_id', $related->id)
            ->where('operation_type', $payload['operation_type'])
            ->lockForUpdate()
            ->pluck('amount')
            ->reduce(
                fn (ExactMoney $total, mixed $amount): ExactMoney => $total->plus(ExactMoney::of((string) $amount, $payload['currency'], 2, 'half_up')),
                ExactMoney::of('0', $payload['currency'], 2, 'half_up'),
            );
        $candidate = $posted->plus(ExactMoney::of($payload['amount'], $payload['currency'], 2, 'half_up'));
        $sale = ExactMoney::of((string) $related->amount, $payload['currency'], 2, 'half_up');
        if ($candidate->isGreaterThan($sale)) {
            throw new InvalidArgumentException('The cumulative payment or refund exceeds the sale amount.');
        }

        return $related;
    }
}
