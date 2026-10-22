<?php

namespace App\Domain\Generation;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Models\GenerationAttempt;

final class GenerationVerifier
{
    public function __construct(private readonly CodingSandbox $sandbox, private readonly SandboxToolMediator $mediator, private readonly WorkspaceAuthorizer $authorizer) {}

    public function run(string $runId, string $taskId): GenerationAttempt
    {
        return (new GenerationTaskRunner(new VerificationCodingAgentProvider, $this->sandbox, $this->mediator, $this->authorizer))->run($runId, $taskId);
    }
}
