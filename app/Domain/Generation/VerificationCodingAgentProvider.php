<?php

namespace App\Domain\Generation;

final class VerificationCodingAgentProvider implements CodingAgentProvider
{
    private int $position = 0;

    private const COMMANDS = ['environment_versions', 'backend_install', 'frontend_install', 'backend_migrate', 'backend_test',
        'frontend_typecheck', 'frontend_test', 'frontend_build', 'network_isolation'];

    public function next(array $context, int $outputTokenBudget, ?int $userId = null): CodingAgentResult
    {
        if ($this->position >= count(self::COMMANDS)) {
            return new CodingAgentResult('Trusted verification sequence finished.', [], true, 0, 0);
        }
        $command = self::COMMANDS[$this->position++];

        return new CodingAgentResult("Run trusted verification command {$command}.", [
            ['tool' => 'run_command', 'path' => null, 'content' => null, 'command_id' => $command],
        ], false, 0, 0);
    }

    public function name(): string
    {
        return 'trusted-verifier';
    }

    public function model(?int $userId = null): string
    {
        return 'fixed-command-sequence-v1';
    }
}
