<?php

namespace App\Domain\Generation;

final readonly class CodexAppServerResult
{
    public function __construct(
        public string $threadId,
        public string $text,
        public ?int $inputTokens,
        public ?int $outputTokens,
    ) {}
}
