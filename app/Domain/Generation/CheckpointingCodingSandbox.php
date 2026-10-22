<?php

namespace App\Domain\Generation;

use App\Models\GenerationArtifact;
use App\Models\GenerationAttempt;
use App\Models\GenerationRun;
use App\Models\GenerationTask;

interface CheckpointingCodingSandbox extends CodingSandbox
{
    public function checkpoint(GenerationRun $run, GenerationTask $task, GenerationAttempt $attempt, string $leaseToken, string $outcome): GenerationArtifact;
}
