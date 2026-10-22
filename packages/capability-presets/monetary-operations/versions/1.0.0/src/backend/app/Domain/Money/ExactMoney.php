<?php

namespace App\Domain\Money;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use JsonSerializable;

final readonly class ExactMoney implements JsonSerializable
{
    private function __construct(
        private BigDecimal $amount,
        public string $currency,
        public int $scale,
        public string $roundingMethod,
    ) {}

    public static function of(string $amount, string $currency, int $scale, string $roundingMethod): self
    {
        if (preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/', $amount) !== 1) {
            throw new InvalidArgumentException('Money must be a plain decimal string.');
        }
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1 || $scale < 0 || $scale > 12) {
            throw new InvalidArgumentException('Currency or scale is invalid.');
        }
        $rounding = match ($roundingMethod) {
            'half_up' => RoundingMode::HalfUp,
            'half_even' => RoundingMode::HalfEven,
            'down' => RoundingMode::Down,
            'up' => RoundingMode::Up,
            default => throw new InvalidArgumentException('Rounding method is invalid.'),
        };

        return new self(BigDecimal::of($amount)->toScale($scale, $rounding), $currency, $scale, $roundingMethod);
    }

    public function plus(self $other): self
    {
        $this->assertCompatible($other);

        return new self($this->amount->plus($other->amount), $this->currency, $this->scale, $this->roundingMethod);
    }

    public function minus(self $other): self
    {
        $this->assertCompatible($other);

        return new self($this->amount->minus($other->amount), $this->currency, $this->scale, $this->roundingMethod);
    }

    public function isGreaterThan(self $other): bool
    {
        $this->assertCompatible($other);

        return $this->amount->isGreaterThan($other->amount);
    }

    public function decimal(): string
    {
        return (string) $this->amount;
    }

    public function jsonSerialize(): string
    {
        return $this->decimal();
    }

    private function assertCompatible(self $other): void
    {
        if ($other->currency !== $this->currency || $other->scale !== $this->scale || $other->roundingMethod !== $this->roundingMethod) {
            throw new InvalidArgumentException('Money operands must share currency, scale, and rounding policy.');
        }
    }
}
