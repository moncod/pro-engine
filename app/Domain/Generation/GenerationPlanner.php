<?php

namespace App\Domain\Generation;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Audit\AuditRecorder;
use App\Domain\ProjectSpec\CanonicalJson;
use App\Domain\ProjectSpec\GenerationConfiguration;
use App\Models\GenerationDispatch;
use App\Models\GenerationRun;
use App\Models\Project;
use App\Models\SpecificationSnapshot;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class GenerationPlanner
{
    public function __construct(
        private readonly WorkspaceAuthorizer $authorizer,
        private readonly AuditRecorder $audit,
        private readonly PresetRegistry $presets,
        private readonly PresetRendererRegistry $renderers,
        private readonly LayoutPresetApplicator $layouts,
    ) {}

    /** @param array<string, mixed> $input */
    public function plan(Project $project, SpecificationSnapshot $snapshot, User $actor, array $input, string $idempotencyKey, bool $maintainer = false): GenerationRun
    {
        $this->authorizer->authorizeProject($actor, $project, WorkspaceCapability::RequestGeneration);
        if ($snapshot->project_id !== $project->id || $snapshot->workspace_id !== $project->workspace_id || $snapshot->approved_at === null) {
            throw ValidationException::withMessages(['snapshot' => 'Generation requires an approved immutable snapshot from this project.']);
        }
        $stack = $snapshot->snapshot['stack'] ?? null;
        if (! is_array($stack)) {
            throw ValidationException::withMessages(['snapshot' => 'Approved snapshot stack selection is malformed.']);
        }
        if (! is_string($stack['selected_preset'] ?? null) || ! is_string($stack['preset_version'] ?? null)) {
            throw ValidationException::withMessages(['preset' => 'Approved snapshot must bind an exact preset identifier and version.']);
        }
        try {
            $preset = $this->presets->resolve($stack['selected_preset'], $stack['preset_version']);
            $renderer = $this->renderers->resolve($preset['id'], $preset['version']);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['preset' => $exception->getMessage()]);
        }
        $generationConfiguration = $stack['generation_configuration'] ?? null;
        if (! is_array($generationConfiguration)) {
            throw ValidationException::withMessages(['generation_configuration' => 'Approved generation configuration is missing or malformed.']);
        }
        $configurationHash = app(GenerationConfiguration::class)->integrityHash($generationConfiguration);
        if ((isset($stack['generation_configuration_hash']) && $stack['generation_configuration_hash'] !== $configurationHash)
            || ($input['generation_configuration'] ?? null) !== $generationConfiguration) {
            throw ValidationException::withMessages([
                'generation_configuration' => 'Preset metadata must bind the exact approved generation configuration and integrity hash.',
            ]);
        }
        $inputUi = $input['ui_configuration'] ?? null;
        $approvedUi = $stack['ui_configuration'] ?? null;
        if (! is_array($inputUi) || ! is_array($approvedUi)
            || CanonicalJson::encode($inputUi) !== CanonicalJson::encode($approvedUi)) {
            throw ValidationException::withMessages([
                'ui_configuration' => 'Layout metadata must bind the exact approved UI configuration.',
            ]);
        }
        if ($preset['version'] === BusinessWebPreset::VERSION) {
            app(GenerationConfiguration::class)->assertLegacyPresetCompatibility($generationConfiguration);
        }
        $critical = collect($this->objectList($snapshot->snapshot['unresolved_issues'] ?? [], 'unresolved issues'))
            ->filter(fn (array $issue): bool => ($issue['critical'] ?? true) === true);
        $conflicts = collect($this->objectList($stack['conflicts'] ?? [], 'stack conflicts'))
            ->filter(fn (array $conflict): bool => ($conflict['mandatory'] ?? false) === true && ($conflict['status'] ?? 'unresolved') === 'unresolved');
        if ($critical->isNotEmpty() || $conflicts->isNotEmpty()) {
            throw ValidationException::withMessages(['snapshot' => 'Resolve critical rules and mandatory preset conflicts before generation.']);
        }
        if (! $maintainer && ! $this->presets->ordinaryGenerationAllowed($preset)) {
            throw ValidationException::withMessages(['preset' => 'This preset version is not supported with passing P10 verification. Ordinary generation remains disabled.']);
        }
        if ($maintainer) {
            $policy = config('presets.maintainer_validation');
            if (! is_array($policy) || ($policy['enabled'] ?? null) !== true || ! is_array($policy['user_ids'] ?? null)
                || ! in_array((string) $actor->id, $policy['user_ids'], true) || ($input['fixture'] ?? null) !== 'synthetic_maintainer_validation_only') {
                throw new AuthorizationException('Maintainer generation planning is disabled, not allowlisted, or not synthetic.');
            }
        }
        if (($input['snapshot_id'] ?? null) !== $snapshot->id || ($input['snapshot_hash'] ?? null) !== $snapshot->content_hash) {
            throw ValidationException::withMessages(['snapshot' => 'Preset metadata must bind the exact approved snapshot ID and hash.']);
        }
        $renderer->validate($input, $maintainer);
        $sourceVersionIds = collect($this->objectList($snapshot->snapshot['source_references'] ?? [], 'source references'))
            ->map(fn (array $reference): mixed => $reference['source_version_id'] ?? null)
            ->filter(fn (mixed $id): bool => is_string($id) && $id !== '')
            ->unique()->sort()->values()->all();
        $extractions = DB::table('ai_extraction_runs')->whereIn('source_version_id', $sourceVersionIds)->where('status', 'ready')
            ->orderBy('source_version_id')->orderByDesc('finished_at')->get()->unique('source_version_id')->map(fn ($run): array => ['id' => $run->id, 'source_version_id' => $run->source_version_id, 'provider' => $run->provider, 'model' => $run->model, 'prompt_version' => $run->prompt_version])->values()->all();
        if (count($extractions) !== count($sourceVersionIds)) {
            throw ValidationException::withMessages(['snapshot' => 'Every frozen source version must have a ready extraction before generation.']);
        }
        $rendered = $renderer->render($input, $maintainer);
        try {
            $rendered = $this->layouts->apply($rendered, $input, $maintainer);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['ui_configuration.surfaces' => $exception->getMessage()]);
        }
        $generatedManifest = json_decode($rendered['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($generatedManifest) || ! is_string($generatedManifest['openapi_sha256'] ?? null)) {
            throw new RuntimeException('Generated preset manifest is malformed.');
        }
        $manifest = ['schema_version' => '1.0.0', 'snapshot_id' => $snapshot->id, 'snapshot_hash' => $snapshot->content_hash,
            'source_version_ids' => $sourceVersionIds, 'extractions' => $extractions, 'preset_id' => $preset['id'], 'preset_version' => $preset['version'],
            'template_tree_hash' => hash('sha256', implode('', array_map(fn (string $bytes, string $path): string => $path."\0".hash('sha256', $bytes), $rendered, array_keys($rendered)))),
            'openapi_sha256' => $generatedManifest['openapi_sha256'], 'technical_contract_approval_id' => $input['technical_contract_approval_id'],
            'layout_preset' => $generatedManifest['layout_preset'] ?? null,
            'layout_presets' => $generatedManifest['layout_presets'] ?? null,
            'generation_configuration' => $input['generation_configuration'],
            'generation_configuration_hash' => $configurationHash,
            'provider' => 'openai', 'model' => config('services.openai.model'), 'prompt_version' => 'coding-agent-1.1.0',
            'dependency_locks' => ['composer' => hash('sha256', $rendered['backend/composer.lock']), 'npm' => hash('sha256', $rendered['web/package-lock.json'])],
            'preset_input' => $input, 'maintainer_validation' => $maintainer, 'live_execution' => 'not_run'];
        $manifestHash = hash('sha256', CanonicalJson::encode($manifest));
        $requirements = collect($this->objectList($input['requirements'] ?? null, 'preset requirements'))
            ->map(fn (array $requirement): mixed => $requirement['code'] ?? null)
            ->filter(fn (mixed $code): bool => is_string($code) && $code !== '')
            ->values()->all();
        $tasks = $this->taskGraph(array_values($requirements), $manifestHash);

        return DB::transaction(function () use ($project, $snapshot, $actor, $preset, $maintainer, $idempotencyKey, $manifest, $manifestHash, $tasks): GenerationRun {
            $existing = GenerationRun::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing) {
                return $existing->load('tasks');
            }
            $run = GenerationRun::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                'specification_snapshot_id' => $snapshot->id, 'initiated_by' => $actor->id, 'preset_id' => $preset['id'], 'preset_version' => $preset['version'],
                'mode' => $maintainer ? 'maintainer_synthetic' : 'ordinary', 'status' => 'planned', 'manifest_hash' => $manifestHash, 'manifest' => $manifest,
                'step_budget' => 250, 'time_budget_seconds' => 12_000, 'token_budget' => 120_000, 'repair_limit' => 2, 'idempotency_key' => $idempotencyKey]);
            foreach ($tasks as $task) {
                $run->tasks()->create($task);
            }
            $first = $run->tasks()->where('key', 'render-base')->firstOrFail();
            GenerationDispatch::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $first->id,
                'status' => 'pending', 'available_at' => now()]);
            $this->audit->record($project->workspace_id, $project->id, $actor, $maintainer ? 'generation.maintainer_validation_planned' : 'generation.planned',
                'generation_run', $run->id, ['manifest_hash' => $manifestHash, 'preset_id' => $preset['id'], 'preset_version' => $preset['version'], 'mode' => $run->mode]);

            return $run->load('tasks');
        });
    }

    /**
     * @param  list<string>  $requirementIds
     * @return list<array<string, mixed>>
     */
    private function taskGraph(array $requirementIds, string $manifestHash): array
    {
        $specs = [
            ['render-base', 'render', [], ['backend/**', 'web/**', 'README.md', 'LICENSES.md', 'generation-manifest.json'], ['render_template'], ['source-tree'], 8, 300, 0],
            ['domain-api', 'implement', ['render-base'], ['backend/app/**', 'backend/database/**', 'backend/routes/**', 'backend/tests/**', 'backend/openapi.json'], ['read_file', 'write_file', 'delete_file'], ['backend-domain', 'approved-openapi-contract'], 56, 1800, 24000],
            ['api-client', 'implement', ['domain-api'], ['web/src/api/**'], ['read_file', 'write_file', 'delete_file'], ['openapi-client'], 28, 900, 12000],
            ['screens', 'implement', ['api-client'], ['web/src/App.vue', 'web/src/main.ts', 'web/src/views/**', 'web/src/router/**', 'web/src/i18n/**', 'web/src/components/**'], ['read_file', 'write_file', 'delete_file'], ['web-screens'], 40, 1500, 24000],
            ['integrate', 'integrate', ['domain-api', 'screens'], ['backend/**', 'web/**'], ['read_file', 'write_file', 'delete_file'], ['integrated-tree'], 36, 900, 12000],
            ['verify', 'verify', ['integrate'], [], ['run_command'], ['version-evidence', 'network-isolation-evidence', 'backend-test-evidence', 'frontend-test-evidence', 'build-evidence'], 12, 900, 0],
        ];

        return array_values(collect($specs)->map(fn (array $item, int $position): array => ['key' => $item[0], 'stage' => $item[1], 'status' => 'planned',
            'depends_on' => $item[2], 'requirement_ids' => $requirementIds, 'input_artifacts' => ['generation-manifest:'.$manifestHash],
            'permitted_paths' => $item[3], 'allowed_tools' => $item[4], 'expected_outputs' => $item[5],
            'acceptance_criteria' => array_merge(['Preserve approved requirement criteria.', 'Do not modify files outside permitted paths.', 'Report unsupported behavior without substitution.'], $item[0] === 'domain-api'
                ? ['Replace fixture-domain behavior when it conflicts with the approved specification.', 'Update backend/openapi.json to describe every implemented business endpoint and schema required by this task.'] : [], $item[0] === 'api-client'
                ? ['Generate the client from the approved backend/openapi.json contract; do not preserve fixture-only resource assumptions.'] : [], $item[0] === 'screens'
                ? ['Replace fixture navigation and screens with workflows derived from the approved specification.'] : [], $item[0] === 'verify'
                ? ['Record environment versions.', 'Verify dependency locks, fresh PostgreSQL migrations, backend acceptance behavior, frontend tests/typecheck/build, and network isolation.', 'A failed or not-run command cannot be reported as passed.'] : []),
            'step_budget' => $item[6], 'time_budget_seconds' => $item[7], 'token_budget' => $item[8], 'position' => $position + 1])->all());
    }

    /** @return list<array<string, mixed>> */
    private function objectList(mixed $value, string $label): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new RuntimeException(ucfirst($label).' must be a list.');
        }
        $objects = [];
        foreach ($value as $item) {
            if (! is_array($item)) {
                throw new RuntimeException(ucfirst($label).' must contain only objects.');
            }
            $objects[] = $item;
        }

        return $objects;
    }
}
