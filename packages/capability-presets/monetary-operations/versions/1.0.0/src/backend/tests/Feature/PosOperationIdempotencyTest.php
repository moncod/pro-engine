<?php

use App\Domain\Money\IdempotencyConflict;
use App\Domain\Money\RecordPosOperation;
use App\Models\PosOperation;
use Illuminate\Support\Facades\DB;

test('identical sale requests reuse the committed result and changed payloads are rejected', function (): void {
    $service = app(RecordPosOperation::class);
    $payload = ['operation_type' => 'sale', 'amount' => '10.00', 'currency' => 'USD'];

    $first = $service->execute('checkout:terminal-1:0001', $payload);
    $replayed = $service->execute('checkout:terminal-1:0001', $payload);

    expect($replayed->id)->toBe($first->id)
        ->and(PosOperation::query()->count())->toBe(1);

    expect(fn () => $service->execute('checkout:terminal-1:0001', [...$payload, 'amount' => '11.00']))
        ->toThrow(IdempotencyConflict::class);
    expect(PosOperation::query()->count())->toBe(1);
});

test('payment and refund limits are exact and failures leave no partial operation', function (): void {
    $service = app(RecordPosOperation::class);
    $sale = $service->execute('checkout:terminal-1:0002', [
        'operation_type' => 'sale', 'amount' => '0.30', 'currency' => 'USD',
    ]);
    $payment = $service->execute('payment:terminal-1:0002', [
        'operation_type' => 'payment', 'related_operation_id' => $sale->id, 'amount' => '0.10', 'currency' => 'USD',
    ]);
    $service->execute('payment:terminal-1:0003', [
        'operation_type' => 'payment', 'related_operation_id' => $sale->id, 'amount' => '0.20', 'currency' => 'USD',
    ]);
    $refund = $service->execute('refund:terminal-1:0002', [
        'operation_type' => 'refund', 'related_operation_id' => $sale->id, 'amount' => '0.30', 'currency' => 'USD',
    ]);

    expect($payment->amount)->toBe('0.10')
        ->and($refund->amount)->toBe('0.30')
        ->and(PosOperation::query()->count())->toBe(4);

    expect(fn () => $service->execute('refund:terminal-1:0003', [
        'operation_type' => 'refund', 'related_operation_id' => $sale->id, 'amount' => '0.01', 'currency' => 'USD',
    ]))->toThrow(InvalidArgumentException::class);
    expect(PosOperation::query()->count())->toBe(4)
        ->and(DB::table('pos_idempotency_records')->where('idempotency_key', 'refund:terminal-1:0003')->exists())->toBeFalse();
});
