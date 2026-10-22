<?php

namespace App\Domain\Ai;

final readonly class AiExtractionResult
{
    /** @param array<string, mixed> $output */
    public function __construct(public array $output, public ?int $inputTokens = null, public ?int $outputTokens = null) {}
}
