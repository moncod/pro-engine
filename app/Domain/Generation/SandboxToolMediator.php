<?php

namespace App\Domain\Generation;

use App\Models\GenerationTask;

final class SandboxToolMediator
{
    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    public function validate(GenerationTask $task, array $request): array
    {
        $tool = $request['tool'] ?? null;
        if (! is_string($tool) || ! in_array($tool, $task->allowed_tools, true)) {
            throw new PresetValidationException(['Tool is not allowed for this task.']);
        }
        if ($tool === 'run_command') {
            $allowed = ['environment_versions', 'network_isolation', 'backend_install', 'backend_migrate', 'backend_test', 'frontend_install', 'frontend_typecheck', 'frontend_test', 'frontend_build'];
            if (! in_array($request['command_id'] ?? null, $allowed, true)) {
                throw new PresetValidationException(['Command ID is not allowlisted.']);
            }

            return ['tool' => 'run_command', 'command_id' => $request['command_id']];
        }
        $path = str_replace('\\', '/', (string) ($request['path'] ?? ''));
        if ($path === '' || str_starts_with($path, '/') || preg_match('#(^|/)\.\.(/|$)#', $path) || str_contains($path, "\0")) {
            throw new PresetValidationException(['Malformed or escaping tool path.']);
        }
        $readOnlyContract = $tool === 'read_file'
            && $task->key === 'api-client'
            && $path === 'backend/openapi.json';
        if (! $readOnlyContract && ! collect($task->permitted_paths)->contains(fn (string $pattern): bool => fnmatch($pattern, $path, FNM_PATHNAME) || (str_ends_with($pattern, '/**') && str_starts_with($path, substr($pattern, 0, -3).'/')))) {
            throw new PresetValidationException(["Path {$path} is outside the task scope."]);
        }
        $content = $request['content'] ?? null;
        if ($tool === 'write_file' && (! is_string($content) || strlen($content) > (int) config('services.coding_agent.max_patch_bytes'))) {
            throw new PresetValidationException(['Patch content is missing or oversized.']);
        }

        $offset = $request['offset'] ?? null;
        $limit = $request['limit'] ?? null;
        if ($tool === 'read_file'
            && (($offset !== null && (! is_int($offset) || $offset < 0 || $offset > 250_000))
                || ($limit !== null && (! is_int($limit) || $limit < 1 || $limit > 50_000)))) {
            throw new PresetValidationException(['Read offset or limit is invalid.']);
        }

        return ['tool' => $tool, 'path' => $path, 'content' => $content,
            'offset' => $tool === 'read_file' ? ($offset ?? 0) : null,
            'limit' => $tool === 'read_file' ? ($limit ?? 16_000) : null];
    }
}
