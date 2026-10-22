<?php

namespace App\Domain\Generation;

use App\Models\GenerationAttempt;
use App\Models\GenerationRun;

interface ProvisionedCodingSandbox extends CodingSandbox
{
    public function prepare(GenerationRun $run, GenerationAttempt $attempt, string $leaseToken): void;

    public function cancel(string $runId): void;
}
