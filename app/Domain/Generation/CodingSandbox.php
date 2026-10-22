<?php

namespace App\Domain\Generation;

interface CodingSandbox
{
    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    public function execute(string $runId, string $attemptId, string $leaseToken, array $request): array;
}
