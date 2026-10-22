<?php

namespace App\Domain\ProjectSpec;

use App\Domain\Generation\PresetRegistry;
use App\Models\Project;
use App\Models\ProjectSpecDraft;
use App\Models\Requirement;
use App\Models\RequirementRevision;
use App\Models\RequirementSourceLink;
use App\Models\SourceSegment;
use App\Models\SpecificationSnapshot;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProjectSpecService
{
    public function __construct(
        private readonly ProjectSpecValidator $validator,
        private readonly PresetRegistry $presets,
    ) {}

    /** @param array<string, mixed> $data */
    public function createRequirement(Project $project, User $actor, array $data): Requirement
    {
        return DB::transaction(function () use ($project, $actor, $data): Requirement {
            Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $prefix = match ($data['type']) {
                'functional' => 'FR', 'nonfunctional' => 'NFR', 'business_rule' => 'BR',
                'constraint' => 'CON', 'deliverable' => 'DEL', 'exclusion' => 'EXC',
                default => throw ValidationException::withMessages(['type' => 'Unsupported requirement type.']),
            };
            $last = Requirement::query()->where('project_id', $project->id)->where('code', 'like', $prefix.'-%')->orderByDesc('code')->value('code');
            $number = $last ? ((int) substr($last, strrpos($last, '-') + 1)) + 1 : 1;

            $requirement = Requirement::query()->create([
                'workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                'code' => sprintf('%s-%03d', $prefix, $number), 'type' => $data['type'],
                'current_revision' => 1, 'lock_version' => 1,
            ]);
            $requirement->revisions()->create([
                'workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                'revision' => 1, 'origin' => $data['origin'], 'title' => $data['title'],
                'statement' => $data['statement'], 'acceptance_criteria' => $data['acceptance_criteria'],
                'created_by' => $actor->id,
            ]);
            Project::query()->whereKey($project->id)->increment('draft_version');

            return $requirement->load('revisions');
        });
    }

    /** @param array<string, mixed> $data */
    public function reviseRequirement(Requirement $requirement, User $actor, array $data, int $expectedLockVersion): Requirement
    {
        return DB::transaction(function () use ($requirement, $actor, $data, $expectedLockVersion): Requirement {
            $locked = Requirement::query()->lockForUpdate()->findOrFail($requirement->id);
            if ($locked->lock_version !== $expectedLockVersion) {
                throw ValidationException::withMessages(['lock_version' => 'The requirement was changed by another editor.']);
            }
            $revision = $locked->current_revision + 1;
            $locked->revisions()->create([
                'workspace_id' => $locked->workspace_id, 'project_id' => $locked->project_id,
                'revision' => $revision, 'origin' => $data['origin'], 'title' => $data['title'],
                'statement' => $data['statement'], 'acceptance_criteria' => $data['acceptance_criteria'],
                'created_by' => $actor->id,
            ]);
            $locked->forceFill(['current_revision' => $revision, 'lock_version' => $expectedLockVersion + 1])->save();
            DB::table('artifact_versions')->where('project_id', $locked->project_id)->where('status', 'available')->update(['status' => 'stale', 'updated_at' => now()]);
            DB::table('document_artifacts')->where('project_id', $locked->project_id)->where('status', 'available')->update(['status' => 'stale', 'updated_at' => now()]);
            Project::query()->whereKey($locked->project_id)->increment('draft_version');

            return $locked->fresh('revisions');
        });
    }

    public function attachEvidence(RequirementRevision $revision, SourceSegment $segment, ?string $quote): RequirementSourceLink
    {
        if ($revision->workspace_id !== $segment->workspace_id || $revision->project_id !== $segment->project_id) {
            throw (new ModelNotFoundException)->setModel(SourceSegment::class, [$segment->id]);
        }
        $effectiveText = $segment->corrected_text ?? $segment->original_text;
        if ($quote !== null && ! str_contains($effectiveText, $quote)) {
            throw ValidationException::withMessages(['quoted_text' => 'The quote does not occur in the retained source segment.']);
        }

        return RequirementSourceLink::query()->create([
            'workspace_id' => $revision->workspace_id, 'project_id' => $revision->project_id,
            'requirement_revision_id' => $revision->id, 'source_segment_id' => $segment->id,
            'quoted_text' => $quote,
        ]);
    }

    public function approve(Project $project, User $actor, ?int $expectedDraftVersion = null): SpecificationSnapshot
    {
        return DB::transaction(function () use ($project, $actor, $expectedDraftVersion): SpecificationSnapshot {
            $lockedProject = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            if ($expectedDraftVersion !== null && $lockedProject->draft_version !== $expectedDraftVersion) {
                throw ValidationException::withMessages(['draft_version' => 'The specification draft changed before approval. Review the latest version.']);
            }
            $hasBlocker = DB::table('clarification_questions')->where('project_id', $project->id)->where('required_for_approval', true)->whereNull('answered_at')->exists();
            if ($hasBlocker) {
                throw ValidationException::withMessages(['questions' => 'Required clarification questions remain unanswered.']);
            }
            $hasConflict = DB::table('specification_conflicts')->where('project_id', $project->id)
                ->where('mandatory', true)->whereNull('resolved_at')->exists();
            if ($hasConflict) {
                throw ValidationException::withMessages(['conflicts' => 'Mandatory specification conflicts remain unresolved.']);
            }

            $requirements = Requirement::query()->where('project_id', $project->id)->orderBy('code')->get();
            $currentRevisions = collect();
            $items = $requirements->map(function (Requirement $requirement) use ($currentRevisions): array {
                $revision = RequirementRevision::query()->where('requirement_id', $requirement->id)->where('revision', $requirement->current_revision)->firstOrFail();
                $currentRevisions->push($revision);

                return ['id' => $requirement->id, 'code' => $requirement->code, 'type' => $requirement->type, 'origin' => $revision->origin,
                    'title' => $revision->title, 'statement' => $revision->statement, 'acceptance_criteria' => $revision->acceptance_criteria, 'revision' => $revision->revision];
            })->all();
            $sourceLinks = RequirementSourceLink::query()->whereIn('requirement_revision_id', $currentRevisions->pluck('id'))->with(['revision', 'segment'])->get();
            $links = $sourceLinks->map(fn (RequirementSourceLink $link): array => [
                'requirement_id' => $link->revision->requirement_id,
                'segment_id' => $link->source_segment_id,
                'source_version_id' => $link->segment->source_version_id,
                'quote' => $link->quoted_text,
            ])->all();
            $draft = ProjectSpecDraft::query()->firstOrNew(['project_id' => $project->id]);
            $generationConfiguration = $draft->stack['generation_configuration'] ?? null;
            if (! is_array($generationConfiguration)) {
                $generationConfiguration = app(GenerationConfiguration::class)->defaults(
                    is_string($draft->stack['preset_version'] ?? null) ? $draft->stack['preset_version'] : null,
                );
            }
            $configuration = app(GenerationConfiguration::class);
            $configuration->validate($generationConfiguration, $items);
            $configuration->assertPresetBinding(
                $generationConfiguration,
                $draft->stack['selected_preset'] ?? 'business-web-laravel-vue-pg',
                $draft->stack['preset_version'] ?? $this->presets->default()['version'],
            );
            $exclusions = collect($items)->where('type', 'exclusion')->pluck('statement')->values()->all();
            $deliverables = collect($items)->where('type', 'deliverable')->pluck('statement')->values()->all();
            $uiConfiguration = app(UiConfiguration::class)->withDefaults(
                is_array($draft->stack['ui_configuration'] ?? null) ? $draft->stack['ui_configuration'] : null,
                $project->name,
            );
            $uiConfiguration = app(UiConfiguration::class)->withRecommendation(
                $uiConfiguration,
                is_array($draft->actors) ? $draft->actors : [],
                is_array($draft->workflows) ? $draft->workflows : [],
                $generationConfiguration,
            );
            $uiConfigurations = app(UiConfiguration::class);
            $uiConfigurations->validate($uiConfiguration);
            $uiConfigurations->validateGenerationCompatibility($uiConfiguration, $generationConfiguration);
            $snapshot = [
                'schema_version' => '1.0.0', 'project' => ['id' => $project->id, 'name' => $project->name],
                'scope' => ['objectives' => $draft->objectives ?? [], 'inclusions' => [], 'exclusions' => $exclusions, 'deliverables' => $deliverables],
                'actors' => $draft->actors ?? [], 'requirements' => $items, 'entities' => $draft->entities ?? [],
                'workflows' => $draft->workflows ?? [], 'api_intentions' => $draft->api_intentions ?? [],
                'stack' => ['selected_preset' => $draft->stack['selected_preset'] ?? 'business-web-laravel-vue-pg',
                    'preset_version' => $draft->stack['preset_version'] ?? $this->presets->default()['version'],
                    'generation_configuration' => $generationConfiguration,
                    'generation_configuration_hash' => $configuration->integrityHash($generationConfiguration),
                    'ui_configuration' => $uiConfiguration,
                    'mandatory_constraints' => $draft->stack['mandatory_constraints'] ?? [],
                    'conflicts' => DB::table('specification_conflicts')->where('project_id', $project->id)->orderBy('created_at')->get()
                        ->map(fn ($conflict) => ['id' => $conflict->id, 'kind' => $conflict->kind, 'description' => $conflict->description,
                            'mandatory' => (bool) $conflict->mandatory, 'decision_id' => $conflict->decision_id,
                            'status' => $conflict->resolved_at ? 'resolved_deviation' : 'unresolved'])->all()],
                'decisions' => DB::table('decisions')->where('project_id', $project->id)->orderBy('created_at')->get()->map(fn ($decision) => ['id' => $decision->id, 'kind' => $decision->kind, 'decision' => $decision->decision])->all(),
                'unresolved_issues' => [], 'source_references' => $links,
            ];
            $this->validator->validate($snapshot);
            $canonical = CanonicalJson::encode($snapshot);
            $version = ((int) SpecificationSnapshot::query()->where('project_id', $project->id)->max('version')) + 1;

            $approved = SpecificationSnapshot::query()->create([
                'workspace_id' => $project->workspace_id, 'project_id' => $project->id, 'version' => $version,
                'schema_version' => '1.0.0', 'snapshot' => $snapshot, 'content_hash' => hash('sha256', $canonical),
                'approved_by' => $actor->id, 'approved_at' => now(),
            ]);

            foreach ($currentRevisions as $revision) {
                $revisionLinks = $sourceLinks->where('requirement_revision_id', $revision->id);
                if ($revisionLinks->isEmpty()) {
                    DB::table('specification_traceability_links')->insert([
                        'id' => (string) Str::uuid(), 'workspace_id' => $project->workspace_id,
                        'project_id' => $project->id, 'specification_snapshot_id' => $approved->id,
                        'requirement_revision_id' => $revision->id, 'source_segment_id' => null,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                foreach ($revisionLinks as $link) {
                    DB::table('specification_traceability_links')->insert([
                        'id' => (string) Str::uuid(), 'workspace_id' => $project->workspace_id,
                        'project_id' => $project->id, 'specification_snapshot_id' => $approved->id,
                        'requirement_revision_id' => $revision->id, 'source_segment_id' => $link->source_segment_id,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            return $approved;
        });
    }
}
