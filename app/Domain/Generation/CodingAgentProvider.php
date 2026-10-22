<?php

namespace App\Domain\Generation;

interface CodingAgentProvider
{
    /** @param array<string, mixed> $context */
    public function next(array $context, int $outputTokenBudget, ?int $userId = null): CodingAgentResult;

    public function name(): string;

    public function model(?int $userId = null): string;
}
