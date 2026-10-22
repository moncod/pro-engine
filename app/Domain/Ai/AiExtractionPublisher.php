<?php

namespace App\Domain\Ai;

use App\Domain\Generation\PresetRegistry;
use App\Domain\ProjectSpec\GenerationConfiguration;
use App\Domain\ProjectSpec\ProjectSpecService;
use App\Domain\ProjectSpec\UiConfiguration;
use App\Models\AiExtractionRun;
use App\Models\ClarificationQuestion;
use App\Models\Project;
use App\Models\ProjectSpecDraft;
use App\Models\RequirementRevision;
use App\Models\SourceClauseCoverage;
use App\Models\SourceSegment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Opis\JsonSchema\Validator;

final class AiExtractionPublisher
{
    public function __construct(
        private readonly ProjectSpecService $specs,
        private readonly PresetRegistry $presets,
    ) {}

    /** @param array<string, mixed> $output */
    public function publish(AiExtractionRun $run, User $actor, array $output): void
    {
        $schema = json_decode(json_encode(ExtractionOutputSchema::schema(), JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
        $data = json_decode(json_encode($output, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
        if (! (new Validator)->validate($data, $schema)->isValid()) {
            throw ValidationException::withMessages(['output' => 'Provider output does not satisfy extraction-output-v1.']);
        }
        foreach (['requirements', 'clarifications', 'conflicts', 'coverage'] as $key) {
            if (! isset($output[$key]) || ! is_array($output[$key])) {
                throw ValidationException::withMessages(['output' => "Missing structured {$key} output."]);
            }
        }
        $segments = SourceSegment::query()->where('project_id', $run->project_id)
            ->where('source_version_id', $run->source_version_id)->get()->keyBy('id');
        if ($segments->isEmpty()) {
            throw ValidationException::withMessages(['source' => 'No readable source segments are available.']);
        }

        DB::transaction(function () use ($run, $actor, $output, $segments): void {
            $lockedRun = AiExtractionRun::query()->lockForUpdate()->findOrFail($run->id);
            if ($lockedRun->published_at) {
                return;
            }
            $project = Project::query()->findOrFail($run->project_id);
            foreach ($output['requirements'] as $claim) {
                $segment = isset($claim['segment_id']) ? $segments->get($claim['segment_id']) : null;
                $quote = $claim['quote'] ?? null;
                $validEvidence = $claim['origin'] !== 'tor_evidence' || ($segment && is_string($quote)
                    && str_contains($segment->corrected_text ?? $segment->original_text, $quote));
                if (! $validEvidence) {
                    DB::table('extraction_claim_quarantine')->insert(['id' => (string) Str::uuid(),
                        'workspace_id' => $run->workspace_id, 'project_id' => $run->project_id,
                        'ai_extraction_run_id' => $run->id, 'reason' => 'unsupported_evidence',
                        'claim' => json_encode($claim, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);

                    continue;
                }
                $revision = RequirementRevision::query()
                    ->where('project_id', $run->project_id)
                    ->where('statement', $claim['statement'])
                    ->latest('revision')
                    ->first();
                if ($revision) {
                    $requirement = $revision->requirement;
                } else {
                    $requirement = $this->specs->createRequirement($project, $actor, $claim);
                    $revision = $requirement->revisions()->firstOrFail();
                }
                if ($segment) {
                    $alreadyLinked = $revision->sourceLinks()->where('source_segment_id', $segment->id)->exists();
                    if (! $alreadyLinked) {
                        $this->specs->attachEvidence($revision, $segment, $quote);
                    }
                }
            }
            foreach ($output['clarifications'] as $question) {
                $ids = array_values(array_filter($question['impacted_segment_ids'], fn ($id) => $segments->has($id)));
                ClarificationQuestion::query()->create(['workspace_id' => $run->workspace_id, 'project_id' => $run->project_id,
                    'question' => $question['question'], 'required_for_approval' => $question['required_for_approval'],
                    'impacted_items' => ['source_segment_ids' => $ids], 'ai_extraction_run_id' => $run->id]);
            }
            foreach ($output['conflicts'] as $conflict) {
                $ids = array_values(array_filter($conflict['segment_ids'], fn ($id) => $segments->has($id)));
                DB::table('specification_conflicts')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $run->workspace_id,
                    'project_id' => $run->project_id, 'ai_extraction_run_id' => $run->id, 'kind' => $conflict['kind'],
                    'description' => $conflict['description'], 'source_segment_ids' => json_encode($ids),
                    'mandatory' => $conflict['mandatory'], 'created_at' => now(), 'updated_at' => now()]);
            }
            $seen = [];
            foreach ($output['coverage'] as $coverage) {
                if (! $segments->has($coverage['segment_id']) || isset($seen[$coverage['segment_id']])) {
                    continue;
                }
                $seen[$coverage['segment_id']] = true;
                SourceClauseCoverage::query()->create(['workspace_id' => $run->workspace_id, 'project_id' => $run->project_id,
                    'source_segment_id' => $coverage['segment_id'], 'ai_extraction_run_id' => $run->id,
                    'status' => $coverage['status'], 'reason' => $coverage['reason']]);
            }
            foreach ($segments as $segment) {
                if (! isset($seen[$segment->id])) {
                    SourceClauseCoverage::query()->create(['workspace_id' => $run->workspace_id, 'project_id' => $run->project_id,
                        'source_segment_id' => $segment->id, 'ai_extraction_run_id' => $run->id,
                        'status' => 'needs_review', 'reason' => 'Provider output did not account for this readable segment.']);
                }
            }
            $statements = collect($output['requirements'])->pluck('statement')->filter()->values()->all();
            $overview = collect($segments)->map(fn (SourceSegment $segment): string => $segment->corrected_text ?? $segment->original_text)
                ->filter()->implode("\n\n");
            $existingDraft = ProjectSpecDraft::query()->where('project_id', $run->project_id)->first();
            if ($existingDraft?->review_status !== 'user_edited') {
                $actors = [
                    ['name' => 'Administrator', 'permissions' => ['Manage users, configuration, and all project records']],
                    ['name' => 'Staff', 'permissions' => ['Manage records within the assigned province']],
                ];
                $workflows = collect($statements)->take(12)->map(fn (string $statement, int $index): array => [
                    'name' => 'Suggested workflow '.($index + 1), 'description' => $statement,
                ])->all();
                $generationConfiguration = app(GenerationConfiguration::class)->defaults();
                $uiConfiguration = app(UiConfiguration::class)->withRecommendation(
                    app(UiConfiguration::class)->defaults($project->name),
                    $actors,
                    $workflows,
                    $generationConfiguration,
                );
                ProjectSpecDraft::query()->updateOrCreate(['project_id' => $run->project_id], [
                    'workspace_id' => $run->workspace_id,
                    'source_version_id' => $run->source_version_id,
                    'ai_extraction_run_id' => $run->id,
                    'overview' => mb_substr($overview, 0, 6000),
                    'objectives' => array_slice($statements, 0, 20),
                    'actors' => $actors,
                    'entities' => [
                        ['name' => 'Province', 'table' => 'provinces'],
                        ['name' => 'Asset', 'table' => 'assets'],
                    ],
                    'workflows' => $workflows,
                    'api_intentions' => [
                        ['resource' => 'assets', 'operations' => ['list', 'create', 'read', 'update']],
                    ],
                    'stack' => [
                        'selected_preset' => 'business-web-laravel-vue-pg',
                        'preset_version' => $this->presets->default()['version'],
                        'generation_configuration' => $generationConfiguration,
                        'ui_configuration' => $uiConfiguration,
                        'mandatory_constraints' => [],
                    ],
                    'review_status' => 'ai_suggested',
                    'updated_by' => null,
                ]);
            }
            Project::query()->whereKey($run->project_id)->increment('draft_version');
            $lockedRun->update(['published_at' => now()]);
        });
    }
}
