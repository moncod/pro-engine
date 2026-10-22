<?php

namespace App\Domain\Ai;

interface AiExtractionProvider
{
    /**
     * @param  list<array{id: string, source_version_id: string, text: string, anchor: array<string, mixed>}>  $segments
     */
    public function extract(array $segments, int $outputTokenBudget, ?int $userId = null): AiExtractionResult;

    public function name(): string;

    public function model(?int $userId = null): string;
}
