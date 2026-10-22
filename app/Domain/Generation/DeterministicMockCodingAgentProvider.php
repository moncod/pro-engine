<?php

namespace App\Domain\Generation;

final class DeterministicMockCodingAgentProvider implements CodingAgentProvider
{
    public function next(array $context, int $outputTokenBudget, ?int $userId = null): CodingAgentResult
    {
        return new CodingAgentResult('DETERMINISTIC MOCK: task completed without live provider execution.', [], true, 10, 10);
    }

    public function name(): string
    {
        return 'deterministic-mock';
    }

    public function model(?int $userId = null): string
    {
        return 'deterministic-mock-not-a-model';
    }
}
