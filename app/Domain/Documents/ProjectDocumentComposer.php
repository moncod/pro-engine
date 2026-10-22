<?php

namespace App\Domain\Documents;

use App\Models\Project;
use App\Models\Requirement;
use App\Models\RequirementRevision;
use App\Models\RequirementSourceLink;
use App\Models\SpecificationSnapshot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** @phpstan-type RequirementItem array{code: string, type: string, title: string, statement: string, acceptance_criteria: list<string>} */
final class ProjectDocumentComposer
{
    /** @return array<string, mixed> */
    public function compose(Project $project, ?SpecificationSnapshot $snapshot, string $language): array
    {
        $requirements = $snapshot ? $this->snapshotRequirements($snapshot) : $this->draftRequirements($project);
        $questions = DB::table('clarification_questions')->where('project_id', $project->id)->whereNull('answered_at')->pluck('question')->all();
        $sourceVersionIds = RequirementSourceLink::query()->where('project_id', $project->id)->with('segment')
            ->get()->pluck('segment.source_version_id')->filter()->unique()->values()->all();
        $allIds = $this->requirementIds($requirements);
        $functional = $requirements->whereIn('type', ['functional', 'business_rule']);
        $quality = $requirements->whereIn('type', ['nonfunctional', 'non_functional', 'constraint']);
        $deliverables = $requirements->where('type', 'deliverable');
        $exclusions = $requirements->where('type', 'exclusion');
        $acceptance = $requirements->filter(fn (array $item): bool => $item['acceptance_criteria'] !== []);
        $gap = 'No confirmed information is available yet. Review and complete this section before formal approval.';

        $groups = [
            $this->group('project-brief-scope', '1. Project Summary and Scope', [
                $this->section('project-brief-scope.overview', 'What this project is for', "Project: {$project->name}\n\nThis document turns the approved TOR requirements into a practical description that business users, reviewers, designers, developers, and testers can use.", $allIds),
                $this->section('project-brief-scope.in-scope', 'What is included', $this->requirementsText($functional, $gap), $this->requirementIds($functional)),
                $this->section('project-brief-scope.out-of-scope', 'What is not included', $this->requirementsText($exclusions, $gap), $this->requirementIds($exclusions)),
            ]),
            $this->group('srs-acceptance', '2. System Requirements and Acceptance', [
                $this->section('srs-acceptance.requirements', 'What the system must do', $this->requirementsText($functional, $gap, true), $this->requirementIds($functional)),
                $this->section('srs-acceptance.quality', 'Quality, security, and operating rules', $this->requirementsText($quality, $gap, true), $this->requirementIds($quality)),
                $this->section('srs-acceptance.acceptance', 'How each requirement will be accepted', $this->acceptanceText($acceptance, $gap), $this->requirementIds($acceptance)),
            ]),
            $this->group('ux-ui', '3. User Experience and Interface', [
                $this->section('ux-ui.journeys', 'User journeys and screens', "Design each screen around the requirements listed below. Keep labels clear, show progress for long-running work, prevent actions that are not currently available, and provide a clear success or error message.\n\n".$this->requirementsText($functional, $gap), $this->requirementIds($functional), true),
            ]),
            $this->group('technical-design', '4. Technical Design, Data, and API', [
                $this->section('technical-design.approach', 'Proposed implementation approach', "Default maintained stack: Laravel REST API, Vue, and PostgreSQL. This is a proposed implementation approach, not proof that code has been generated or tested.\n\nTechnical decisions must trace back to these requirements:\n".$this->compactList($requirements), $allIds, true),
                $this->section('technical-design.data-api', 'Data and API decisions still required', 'Confirm entities, fields, validation rules, permissions, API inputs and outputs, error handling, audit needs, and retention rules before implementation. Do not infer sensitive or contractual rules that are absent from the TOR.', $allIds, true),
            ]),
            $this->group('delivery-plan', '5. Delivery Plan and Responsibilities', [
                $this->section('delivery-plan.outputs', 'Expected deliverables', $this->requirementsText($deliverables, $gap), $this->requirementIds($deliverables)),
                $this->section('delivery-plan.plan', 'Plan, ownership, estimates, and risks', 'Confirm the responsible person, delivery order, estimate unit, assumptions, dependencies, exclusions, and major risks. Estimates are not considered approved until these items are recorded.', $allIds, true),
            ]),
            $this->group('test-uat', '6. Test Plan and User Acceptance', [
                $this->section('test-uat.cases', 'Tests users can understand', $this->acceptanceText($acceptance, $gap), $this->requirementIds($acceptance), true),
                $this->section('test-uat.status', 'Current verification status', 'No test result is claimed by this document. Record the actual result, evidence, tester, date, and any defect for each test. Final UAT requires a recorded decision by an authorized person.', $allIds, true),
            ]),
            $this->group('deployment-handover', '7. Deployment and Handover', [
                $this->section('deployment-handover.guide', 'What must be ready for handover', "Prepare installation steps, environment variables without secrets, database migration and rollback steps, backup and recovery instructions, monitoring, access roles, support contacts, and a short user guide. Mark each item complete only when working evidence exists.\n\nExpected outputs:\n".$this->requirementsText($deliverables, $gap), $this->requirementIds($deliverables), true),
                $this->section('deployment-handover.traceability', 'Requirement source traceability', 'The references below preserve requirement codes and original TOR locations. Quoted evidence remains in its original language so reviewers can verify the meaning against the source.', $allIds, false, $this->provenance($project, $language)),
            ]),
        ];

        return [
            'title' => $project->name.' — Practical Project Document', 'language' => $language,
            'state' => $snapshot ? 'approved' : 'draft', 'snapshot_id' => $snapshot?->id, 'snapshot_hash' => $snapshot?->content_hash,
            'generation_configuration_hash' => $snapshot?->snapshot['stack']['generation_configuration_hash'] ?? null,
            'template_version' => '1.0.0', 'source_version_ids' => $sourceVersionIds,
            'glossary' => ['requirement' => $language === 'km' ? 'តម្រូវការ' : 'requirement', 'acceptance criteria' => $language === 'km' ? 'លក្ខខណ្ឌទទួលយក' : 'acceptance criteria'],
            'translation_review' => $language === 'km' ? ['This Khmer version is AI-assisted. A Khmer-speaking domain reviewer should verify legal, contractual, and specialized terminology before formal sign-off.'] : [],
            'localization_status' => $language === 'km' ? 'pending' : 'not_required',
            'unresolved_questions' => $questions, 'groups' => $groups,
        ];
    }

    /** @param iterable<int, RequirementItem> $requirements */
    private function requirementsText(iterable $requirements, string $empty, bool $includeAcceptance = false): string
    {
        $lines = [];
        foreach ($requirements as $item) {
            $text = "{$item['code']} — {$item['title']}\nWhat is required: {$item['statement']}";
            if ($includeAcceptance && $item['acceptance_criteria'] !== []) {
                $text .= "\nHow to confirm it:\n".collect($item['acceptance_criteria'])->map(fn (string $criterion): string => "• {$criterion}")->implode("\n");
            }
            $lines[] = $text;
        }

        return $lines === [] ? $empty : implode("\n\n", $lines);
    }

    /** @param iterable<int, RequirementItem> $requirements */
    private function acceptanceText(iterable $requirements, string $empty): string
    {
        $lines = [];
        foreach ($requirements as $item) {
            $criteria = array_map(fn (string $criterion): string => "• {$criterion}", $item['acceptance_criteria']);
            $lines[] = "{$item['code']} — {$item['title']}\n".implode("\n", $criteria);
        }

        return $lines === [] ? $empty : implode("\n\n", $lines);
    }

    /** @param iterable<int, RequirementItem> $requirements */
    private function compactList(iterable $requirements): string
    {
        $lines = [];
        foreach ($requirements as $item) {
            $lines[] = "• {$item['code']} — {$item['title']}";
        }

        return $lines === [] ? 'No requirements have been recorded.' : implode("\n", $lines);
    }

    /** @param list<string> $requirementIds
     * @param  list<string>  $provenance
     * @return array<string, mixed>
     */
    private function section(string $key, string $heading, string $body, array $requirementIds, bool $provisional = false, array $provenance = []): array
    {
        return ['key' => $key, 'heading' => $heading, 'body' => $body, 'requirement_ids' => $requirementIds,
            'provenance' => $provenance, 'provisional' => $provisional];
    }

    /** @param list<array<string, mixed>> $sections
     * @return array<string, mixed>
     */
    private function group(string $slug, string $title, array $sections): array
    {
        return compact('slug', 'title', 'sections');
    }

    /** @return Collection<int, RequirementItem> */
    private function draftRequirements(Project $project): Collection
    {
        return Requirement::query()->where('project_id', $project->id)->orderBy('code')->get()->map(function (Requirement $requirement): array {
            $revision = RequirementRevision::query()->where('requirement_id', $requirement->id)->where('revision', $requirement->current_revision)->firstOrFail();

            return ['code' => $requirement->code, 'type' => $requirement->type, 'title' => $revision->title ?: $requirement->code,
                'statement' => $revision->statement, 'acceptance_criteria' => $this->stringList($revision->acceptance_criteria)];
        });
    }

    /** @return Collection<int, RequirementItem> */
    private function snapshotRequirements(SpecificationSnapshot $snapshot): Collection
    {
        $raw = $snapshot->snapshot['requirements'] ?? null;
        if (! is_array($raw) || ! array_is_list($raw)) {
            throw new \UnexpectedValueException('Approved specification requirements are malformed.');
        }

        return collect($raw)->map(function ($requirement): array {
            if (! is_array($requirement) || ! is_string($requirement['code'] ?? null) || ! is_string($requirement['statement'] ?? null)) {
                throw new \UnexpectedValueException('Approved specification requirement is malformed.');
            }

            return ['code' => $requirement['code'], 'type' => (string) ($requirement['type'] ?? 'functional'),
                'title' => (string) ($requirement['title'] ?? $requirement['code']), 'statement' => $requirement['statement'],
                'acceptance_criteria' => $this->stringList($requirement['acceptance_criteria'] ?? null)];
        });
    }

    /** @param iterable<int, RequirementItem> $requirements
     * @return list<string>
     */
    private function requirementIds(iterable $requirements): array
    {
        $ids = [];
        foreach ($requirements as $item) {
            $ids[] = $item['code'];
        }

        return $ids;
    }

    /** @return list<string> */
    private function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $strings = [];
        foreach ($value as $item) {
            if (is_string($item)) {
                $strings[] = $item;
            }
        }

        return $strings;
    }

    /** @return list<string> */
    private function provenance(Project $project, string $language): array
    {
        $km = $language === 'km';

        return array_values(RequirementSourceLink::query()->where('requirement_source_links.project_id', $project->id)
            ->with(['segment', 'revision.requirement'])->get()->map(function (RequirementSourceLink $link) use ($km): string {
                $anchor = $link->segment->anchor;
                $location = $link->segment->anchor_type === 'pdf'
                    ? ($km ? 'PDF ទំព័រ ' : 'PDF page ').($anchor['physical_page'] ?? '?').' bbox '.implode(',', $anchor['bbox'] ?? [])
                    : ($km ? 'DOCX ទីតាំង ' : 'DOCX location ').collect($anchor)->map(fn ($value, $key) => $key.'='.$value)->implode(' ');

                return $link->revision->requirement->code.' — '.$location.($link->quoted_text ? ' — “'.$link->quoted_text.'”' : '');
            })->values()->all());
    }
}
