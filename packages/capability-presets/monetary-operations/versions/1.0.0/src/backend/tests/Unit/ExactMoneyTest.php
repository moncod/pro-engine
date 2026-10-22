<?php

use App\Domain\Money\ExactMoney;
use InvalidArgumentException;

test('money arithmetic is exact and JSON remains a decimal string', function () {
    $total = ExactMoney::of('0.10', 'USD', 2, 'half_even')
        ->plus(ExactMoney::of('0.20', 'USD', 2, 'half_even'));

    expect($total->decimal())->toBe('0.30')
        ->and(json_encode(['amount' => $total], JSON_THROW_ON_ERROR))->toBe('{"amount":"0.30"}');
});

test('rounding is explicit and incompatible operands are rejected', function () {
    expect(ExactMoney::of('1.005', 'USD', 2, 'half_up')->decimal())->toBe('1.01')
        ->and(ExactMoney::of('1.005', 'USD', 2, 'half_even')->decimal())->toBe('1.00')
        ->and(fn () => ExactMoney::of('1e3', 'USD', 2, 'half_up'))
        ->toThrow(InvalidArgumentException::class, 'plain decimal string')
        ->and(fn () => ExactMoney::of('1.00', 'USD', 2, 'half_up')->plus(
            ExactMoney::of('1.00', 'KHR', 2, 'half_up'),
        ))->toThrow(InvalidArgumentException::class, 'share currency');
});
