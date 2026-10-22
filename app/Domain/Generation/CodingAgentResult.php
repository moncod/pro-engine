<?php

namespace App\Domain\Generation;

final readonly class CodingAgentResult
{
    /** @param list<array<string, mixed>> $requests */
    public function __construct(public string $summary, public array $requests, public bool $complete, public ?int $inputTokens, public ?int $outputTokens) {}
}
