<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Generation\PresetRegistry;
use App\Domain\ProjectSpec\GenerationConfiguration;
use App\Domain\ProjectSpec\ProjectSpecService;
use App\Domain\ProjectSpec\UiConfiguration;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectSpecDraft;
use App\Models\Requirement;
use App\Models\RequirementRevision;
use App\Models\SourceSegment;
use App\Models\SpecificationSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectSpecController extends Controller
{
    public function __construct(
        private readonly ProjectSpecService $service,
        private readonly WorkspaceAuthorizer $authorizer,
        private readonly AuditRecorder $audit,
        private readonly PresetRegistry $presets,
        private readonly GenerationConfiguration $generationConfigurations,
    ) {}

    public function requirements(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $requirements = Requirement::query()
            ->where('project_id', $project->id)
            ->with(['revisions' => fn ($query) => $query->orderByDesc('revision')])
            ->orderBy('code')
            ->get();

        $proposals = DB::table('document_change_proposals')
            ->where('project_id', $project->id)
            ->where('status', 'needs_review')
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($proposal): object {
                $proposal->requirement_ids = is_string($proposal->requirement_ids)
                    ? json_decode($proposal->requirement_ids, true, 512, JSON_THROW_ON_ERROR)
                    : $proposal->requirement_ids;

                return $proposal;
            });

        return response()->json(['data' => $requirements, 'meta' => [
            'draft_version' => $project->draft_version,
            'document_change_proposals' => $proposals,
        ]]);
    }

    public function draft(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);

        $draft = ProjectSpecDraft::query()->where('project_id', $project->id)->first();
        if ($draft) {
            $stack = $draft->stack ?? [];
            if (! is_array($stack['generation_configuration'] ?? null)) {
                $stack['generation_configuration'] = app(GenerationConfiguration::class)->defaults(
                    is_string($stack['preset_version'] ?? null) ? $stack['preset_version'] : null,
                );
            }
            $stack['ui_configuration'] = app(UiConfiguration::class)->withDefaults(
                is_array($stack['ui_configuration'] ?? null) ? $stack['ui_configuration'] : null,
                $project->name,
            );
            $stack['ui_configuration'] = app(UiConfiguration::class)->withRecommendation(
                $stack['ui_configuration'],
                is_array($draft->actors) ? $draft->actors : [],
                is_array($draft->workflows) ? $draft->workflows : [],
                $stack['generation_configuration'],
            );
            $draft->setAttribute('stack', $stack);
        }

        return response()->json(['data' => $draft]);
    }

    public function updateDraft(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::EditDraft);
        $data = $request->validate([
            'overview' => ['nullable', 'string', 'max:20000'],
            'objectives' => ['required', 'array', 'max:50'],
            'objectives.*' => ['required', 'string', 'max:2000'],
            'actors' => ['required', 'array', 'max:30'],
            'actors.*.name' => ['required', 'string', 'max:120'],
            'actors.*.permissions' => ['required', 'array', 'max:30'],
            'actors.*.permissions.*' => ['required', 'string', 'max:1000'],
            'entities' => ['required', 'array', 'max:20'],
            'entities.*.name' => ['required', 'regex:/^[A-Z][A-Za-z0-9]{1,63}$/'],
            'entities.*.table' => ['required', 'regex:/^[a-z][a-z0-9_]{1,63}$/'],
            'workflows' => ['required', 'array', 'max:50'],
            'workflows.*.name' => ['required', 'string', 'max:160'],
            'workflows.*.description' => ['required', 'string', 'max:3000'],
            'api_intentions' => ['required', 'array', 'max:30'],
            'stack' => ['required', 'array'],
            'stack.selected_preset' => ['required', 'in:business-web-laravel-vue-pg'],
            'stack.preset_version' => ['required', Rule::in(collect($this->presets->all())
                ->where('id', 'business-web-laravel-vue-pg')->pluck('version')->all())],
            'stack.generation_configuration' => ['sometimes', 'array'],
            'stack.generation_configuration.standard_profile' => ['required_with:stack.generation_configuration', 'array'],
            'stack.generation_configuration.standard_profile.id' => ['required_with:stack.generation_configuration', 'string', 'max:100'],
            'stack.generation_configuration.standard_profile.version' => ['required_with:stack.generation_configuration', 'regex:/^[0-9]+\.[0-9]+\.[0-9]+$/'],
            'stack.generation_configuration.capabilities' => ['required_with:stack.generation_configuration', 'array', 'size:11'],
            'stack.generation_configuration.capabilities.*.name' => ['required', Rule::in(GenerationConfiguration::CAPABILITIES)],
            'stack.generation_configuration.capabilities.*.state' => ['required', Rule::in(['enabled', 'not_applicable', 'unsupported', 'blocked'])],
            'stack.generation_configuration.capabilities.*.reason' => ['required', 'string', 'max:2000'],
            'stack.generation_configuration.capabilities.*.requirement_references' => ['present', 'array'],
            'stack.generation_configuration.capabilities.*.requirement_references.*' => ['string', 'regex:/^[A-Z]{2,4}-[0-9]{3,}$/'],
            'stack.generation_configuration.architecture' => ['required_with:stack.generation_configuration', 'array'],
            'stack.generation_configuration.architecture.style' => ['required_with:stack.generation_configuration', 'in:modular_monolith'],
            'stack.generation_configuration.architecture.platforms' => ['required_with:stack.generation_configuration', 'array', 'min:1'],
            'stack.generation_configuration.toolchain' => ['required_with:stack.generation_configuration', 'array'],
            'stack.generation_configuration.ui_preset' => ['required_with:stack.generation_configuration', 'array'],
            'stack.generation_configuration.languages' => ['required_with:stack.generation_configuration', 'array'],
            'stack.generation_configuration.business_timezone' => ['required_with:stack.generation_configuration', 'timezone:all'],
            'stack.generation_configuration.authorization' => ['required_with:stack.generation_configuration', 'array'],
            'stack.generation_configuration.financial_policy' => ['present_with:stack.generation_configuration', 'nullable', 'array'],
            'stack.generation_configuration.synchronization_policy' => ['present_with:stack.generation_configuration', 'nullable', 'array'],
            'stack.generation_configuration.required_documentation' => ['required_with:stack.generation_configuration', 'array'],
            'stack.generation_configuration.required_exports' => ['required_with:stack.generation_configuration', 'array'],
            'stack.generation_configuration.approved_deviations' => ['present_with:stack.generation_configuration', 'array'],
            'stack.generation_configuration.exclusions' => ['present_with:stack.generation_configuration', 'array'],
            'stack.ui_configuration' => ['required', 'array'],
            'stack.ui_configuration.configuration_version' => ['required', 'in:1.0.0'],
            'stack.ui_configuration.layout' => ['required', Rule::in(['top-navigation', 'compact-sidebar', 'business-sidebar', 'sidebar-workspace', 'adaptive-bottom-navigation', 'adaptive-drawer-navigation'])],
            'stack.ui_configuration.primary_color' => ['required', 'in:#087f5b'],
            'stack.ui_configuration.brand_name' => ['required', 'string', 'max:120'],
            'stack.ui_configuration.logo' => ['present', 'nullable', Rule::in([null])],
            'stack.ui_configuration.branding' => ['required', 'array:name,logo'],
            'stack.ui_configuration.branding.name' => ['required', 'string', 'max:120'],
            'stack.ui_configuration.branding.logo' => ['present', 'nullable', Rule::in([null])],
            'stack.ui_configuration.navigation' => ['required', 'array:version,surface,home_destination,primary_items,utility_actions'],
            'stack.ui_configuration.navigation.version' => ['required', 'in:1.0.0'],
            'stack.ui_configuration.navigation.surface' => ['required', Rule::in(['web_portal', 'web_administration', 'flutter_mobile'])],
            'stack.ui_configuration.navigation.home_destination' => ['required', 'array:id,route,labels,visible_to'],
            'stack.ui_configuration.navigation.home_destination.id' => ['required', 'in:assets'],
            'stack.ui_configuration.navigation.home_destination.route' => ['required', 'in:/assets'],
            'stack.ui_configuration.navigation.home_destination.labels' => ['required', 'array:en,km'],
            'stack.ui_configuration.navigation.home_destination.labels.en' => ['required', 'string', 'max:80'],
            'stack.ui_configuration.navigation.home_destination.labels.km' => ['required', 'string', 'max:80'],
            'stack.ui_configuration.navigation.home_destination.visible_to' => ['required', 'array', 'size:2'],
            'stack.ui_configuration.navigation.home_destination.visible_to.0' => ['required', 'in:admin'],
            'stack.ui_configuration.navigation.home_destination.visible_to.1' => ['required', 'in:staff'],
            'stack.ui_configuration.navigation.primary_items' => ['present', 'array', 'size:0'],
            'stack.ui_configuration.navigation.utility_actions' => ['required', 'array', 'size:2'],
            'stack.ui_configuration.navigation.utility_actions.0' => ['required', 'array:id,visible_to'],
            'stack.ui_configuration.navigation.utility_actions.0.id' => ['required', 'in:language_switcher'],
            'stack.ui_configuration.navigation.utility_actions.0.visible_to' => ['required', 'array', 'size:2'],
            'stack.ui_configuration.navigation.utility_actions.0.visible_to.0' => ['required', 'in:admin'],
            'stack.ui_configuration.navigation.utility_actions.0.visible_to.1' => ['required', 'in:staff'],
            'stack.ui_configuration.navigation.utility_actions.1' => ['required', 'array:id,visible_to'],
            'stack.ui_configuration.navigation.utility_actions.1.id' => ['required', 'in:sign_out'],
            'stack.ui_configuration.navigation.utility_actions.1.visible_to' => ['required', 'array', 'size:2'],
            'stack.ui_configuration.navigation.utility_actions.1.visible_to.0' => ['required', 'in:admin'],
            'stack.ui_configuration.navigation.utility_actions.1.visible_to.1' => ['required', 'in:staff'],
            'stack.ui_configuration.appearance' => ['required', 'in:light'],
            'stack.ui_configuration.density' => ['required', 'in:comfortable'],
            'stack.ui_configuration.languages' => ['required', 'array', 'size:2'],
            'stack.ui_configuration.languages.0' => ['required', 'in:en'],
            'stack.ui_configuration.languages.1' => ['required', 'in:km'],
            'stack.ui_configuration.surfaces' => ['required', 'array', 'size:3'],
            'stack.ui_configuration.surfaces.web_administration' => ['required', 'array', 'size:3'],
            'stack.ui_configuration.surfaces.web_administration.enabled' => ['required', 'boolean'],
            'stack.ui_configuration.surfaces.web_administration.target' => ['required', 'in:web'],
            'stack.ui_configuration.surfaces.web_administration.preset' => ['present', 'nullable', 'array:id,version'],
            'stack.ui_configuration.surfaces.web_administration.preset.id' => ['sometimes', 'required', Rule::in(['compact-sidebar', 'business-sidebar'])],
            'stack.ui_configuration.surfaces.web_administration.preset.version' => ['sometimes', 'required', 'in:1.0.0'],
            'stack.ui_configuration.surfaces.web_portal' => ['required', 'array', 'size:3'],
            'stack.ui_configuration.surfaces.web_portal.enabled' => ['required', 'boolean'],
            'stack.ui_configuration.surfaces.web_portal.target' => ['required', 'in:web'],
            'stack.ui_configuration.surfaces.web_portal.preset' => ['present', 'nullable', 'array:id,version'],
            'stack.ui_configuration.surfaces.web_portal.preset.id' => ['sometimes', 'required', Rule::in(['top-navigation', 'sidebar-workspace'])],
            'stack.ui_configuration.surfaces.web_portal.preset.version' => ['sometimes', 'required', 'in:1.0.0'],
            'stack.ui_configuration.surfaces.flutter_mobile' => ['required', 'array', 'size:3'],
            'stack.ui_configuration.surfaces.flutter_mobile.enabled' => ['required', 'boolean'],
            'stack.ui_configuration.surfaces.flutter_mobile.target' => ['required', 'in:mobile'],
            'stack.ui_configuration.surfaces.flutter_mobile.preset' => ['present', 'nullable', 'array:id,version'],
            'stack.ui_configuration.surfaces.flutter_mobile.preset.id' => ['sometimes', 'required', Rule::in(['adaptive-bottom-navigation', 'adaptive-drawer-navigation'])],
            'stack.ui_configuration.surfaces.flutter_mobile.preset.version' => ['sometimes', 'required', 'in:1.0.0'],
            'stack.mandatory_constraints' => ['present', 'array', 'max:30'],
            'stack.mandatory_constraints.*' => ['required', 'string', 'max:1000'],
        ]);
        $requirements = Requirement::query()
            ->where('project_id', $project->id)
            ->orderBy('code')
            ->get(['code'])
            ->map(fn (Requirement $requirement): array => ['code' => $requirement->code])
            ->all();
        $configuration = $data['stack']['generation_configuration'];
        $this->generationConfigurations->validate($configuration, $requirements);
        $this->generationConfigurations->assertPresetBinding(
            $configuration,
            $data['stack']['selected_preset'],
            $data['stack']['preset_version'],
        );
        $data['stack']['ui_configuration'] = app(UiConfiguration::class)->withRecommendation(
            $data['stack']['ui_configuration'],
            $data['actors'],
            $data['workflows'],
            $configuration,
        );
        $uiConfigurations = app(UiConfiguration::class);
        $uiConfigurations->validate($data['stack']['ui_configuration']);
        $uiConfigurations->validateGenerationCompatibility($data['stack']['ui_configuration'], $configuration);
        $draft = ProjectSpecDraft::query()->updateOrCreate(
            ['project_id' => $project->id],
            [...$data, 'workspace_id' => $project->workspace_id, 'review_status' => 'user_edited', 'updated_by' => $request->user()->id],
        );
        Project::query()->whereKey($project->id)->increment('draft_version');
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'specification.draft_updated', 'project_spec_draft', $draft->id, [
            'draft_version' => $project->fresh()->draft_version,
        ], $request);

        return response()->json(['data' => $draft]);
    }

    public function storeRequirement(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::EditDraft);
        $data = $request->validate($this->requirementRules());
        $requirement = $this->service->createRequirement($project, $request->user(), $data);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'requirement.created', 'requirement', $requirement->id, [
            'code' => $requirement->code,
        ], $request);

        return response()->json(['data' => $requirement], 201);
    }

    public function updateRequirement(Request $request, Project $project, Requirement $requirement): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::EditDraft);
        abort_unless($requirement->project_id === $project->id, 404);
        $data = $request->validate([
            ...$this->requirementRules(false),
            'lock_version' => ['required', 'integer', 'min:1'],
            'document_change_proposal_id' => ['nullable', 'uuid'],
        ]);
        $proposalId = $data['document_change_proposal_id'] ?? null;
        $updated = DB::transaction(function () use ($proposalId, $project, $requirement, $request, $data): Requirement {
            $proposal = null;
            if ($proposalId !== null) {
                $proposal = DB::table('document_change_proposals')->where('id', $proposalId)->lockForUpdate()->first();
                abort_unless($proposal && $proposal->project_id === $project->id && $proposal->status === 'needs_review', 409);
                $codes = is_string($proposal->requirement_ids)
                    ? json_decode($proposal->requirement_ids, true, 512, JSON_THROW_ON_ERROR)
                    : $proposal->requirement_ids;
                abort_unless(is_array($codes) && in_array($requirement->code, $codes, true), 422,
                    'The selected requirement is not linked to this document proposal.');
            }

            $revised = $this->service->reviseRequirement($requirement, $request->user(), $data, $data['lock_version']);
            if ($proposal !== null) {
                $revisionId = RequirementRevision::query()
                    ->where('requirement_id', $requirement->id)
                    ->where('revision', $revised->current_revision)
                    ->value('id');
                DB::table('document_change_proposals')->where('id', $proposalId)->update([
                    'status' => 'accepted',
                    'resolved_by' => $request->user()->id,
                    'resolved_requirement_revision_id' => $revisionId,
                    'resolved_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $revised;
        });
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'requirement.revised', 'requirement', $requirement->id, [
            'code' => $requirement->code,
            'revision' => $updated->current_revision,
            'document_change_proposal_id' => $proposalId,
        ], $request);

        return response()->json(['data' => $updated]);
    }

    public function resolveDocumentProposal(Request $request, Project $project, string $proposal): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::EditDraft);
        $data = $request->validate([
            'decision' => ['required', 'in:rejected'],
            'note' => ['required', 'string', 'max:3000'],
        ]);
        $updated = DB::table('document_change_proposals')
            ->where('id', $proposal)
            ->where('project_id', $project->id)
            ->where('status', 'needs_review')
            ->update([
                'status' => $data['decision'],
                'resolved_by' => $request->user()->id,
                'resolution_note' => $data['note'],
                'resolved_at' => now(),
                'updated_at' => now(),
            ]);
        abort_unless($updated === 1, 409);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'document.requirement_change_rejected',
            'document_change_proposal', $proposal, ['note' => $data['note']], $request);

        return response()->json(['data' => ['id' => $proposal, 'status' => 'rejected']]);
    }

    public function attachEvidence(Request $request, Project $project, RequirementRevision $revision): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::EditDraft);
        abort_unless($revision->project_id === $project->id, 404);
        $data = $request->validate(['source_segment_id' => ['required', 'uuid'], 'quoted_text' => ['nullable', 'string']]);
        $segment = SourceSegment::query()->whereKey($data['source_segment_id'])->firstOrFail();
        $link = $this->service->attachEvidence($revision, $segment, $data['quoted_text'] ?? null);

        return response()->json(['data' => $link], 201);
    }

    public function approve(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::ApproveSpecification);
        $data = $request->validate(['draft_version' => ['required', 'integer', 'min:1']]);
        $snapshot = $this->service->approve($project, $request->user(), $data['draft_version']);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'specification.approved', 'specification_snapshot', $snapshot->id, ['version' => $snapshot->version, 'content_hash' => $snapshot->content_hash], $request);

        return response()->json(['data' => $snapshot], 201);
    }

    public function traceability(Request $request, Project $project, SpecificationSnapshot $snapshot): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        abort_unless($snapshot->project_id === $project->id, 404);
        $links = DB::table('specification_traceability_links as trace')
            ->join('requirement_revisions as revisions', 'revisions.id', '=', 'trace.requirement_revision_id')
            ->join('requirements', 'requirements.id', '=', 'revisions.requirement_id')
            ->leftJoin('source_segments as segments', 'segments.id', '=', 'trace.source_segment_id')
            ->leftJoin('requirement_source_links as evidence', function ($join): void {
                $join->on('evidence.requirement_revision_id', '=', 'trace.requirement_revision_id')
                    ->on('evidence.source_segment_id', '=', 'trace.source_segment_id');
            })
            ->where('trace.specification_snapshot_id', $snapshot->id)
            ->orderBy('requirements.code')
            ->get([
                'requirements.id as requirement_id', 'requirements.code as requirement_code',
                'revisions.revision as requirement_revision', 'segments.id as source_segment_id',
                'segments.anchor_type as source_anchor_type', 'segments.anchor as source_anchor',
                'evidence.quoted_text',
            ])
            ->map(fn ($link): array => [
                'requirement_id' => $link->requirement_id,
                'requirement_code' => $link->requirement_code,
                'requirement_revision' => $link->requirement_revision,
                'source_segment_id' => $link->source_segment_id,
                'source_anchor_type' => $link->source_anchor_type,
                'source_anchor' => is_string($link->source_anchor) ? json_decode($link->source_anchor, true) : $link->source_anchor,
                'quoted_text' => $link->quoted_text,
                'evidence_status' => $link->source_segment_id ? 'linked' : 'missing',
            ]);

        return response()->json(['data' => ['snapshot' => $snapshot, 'links' => $links]]);
    }

    /** @return array<string, list<string>> */
    private function requirementRules(bool $includeType = true): array
    {
        return array_filter([
            'type' => $includeType ? ['required', 'in:functional,nonfunctional,business_rule,constraint,deliverable,exclusion'] : null,
            'origin' => ['required', 'in:tor_evidence,user_decision,ai_proposal'],
            'title' => ['required', 'string', 'max:255'],
            'statement' => ['required', 'string', 'max:10000'],
            'acceptance_criteria' => ['required', 'array', 'min:1'],
            'acceptance_criteria.*' => ['required', 'string', 'max:2000'],
        ]);
    }
}
