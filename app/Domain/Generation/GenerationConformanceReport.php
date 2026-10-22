<?php

namespace App\Domain\Generation;

use App\Models\DocumentArtifact;
use App\Models\DocumentSet;
use App\Models\GenerationArtifact;
use App\Models\GenerationPreview;
use App\Models\GenerationRun;

final class GenerationConformanceReport
{
    /**
     * @param  iterable<DocumentArtifact>  $documents
     * @return array<string, mixed>
     */
    public function build(GenerationRun $run, GenerationArtifact $source, iterable $documents): array
    {
        $verified = $source->status === 'verified' && ($run->status === 'completed' || $source->kind === 'merged-source');
        $configuration = $run->manifest['generation_configuration'] ?? null;
        $configuration = is_array($configuration) ? $configuration : [];
        $profile = is_array($configuration['standard_profile'] ?? null) ? $configuration['standard_profile'] : [];
        $documentLanguages = collect($documents)->map(function (DocumentArtifact $artifact): ?string {
            return DocumentSet::query()->whereKey($artifact->document_set_id)->value('language');
        })->filter()->unique()->sort()->values()->all();
        $preview = GenerationPreview::query()->where('generation_run_id', $run->id)
            ->where('source_sha256', $source->sha256)->latest()->first();

        $checks = [
            $this->check('profile_binding', 'Exact standard profile and version are bound to the approved snapshot.', $profile !== [], $source,
                $profile !== [] ? 'Profile binding is present in the immutable generation manifest.' : 'No standard profile binding was recorded.'),
            $this->check('dependency_locks', 'Selected dependencies are committed in exact lockfiles and install successfully.', $verified, $source,
                $verified ? 'Composer and npm locked installation passed isolated verification.' : 'Locked dependency installation is not verified for this revision.'),
            $this->check('postgresql_migrations', 'Migrations apply to a clean PostgreSQL database.', $verified, $source,
                $verified ? 'Fresh PostgreSQL migration and seed command passed.' : 'Migration verification did not pass for this revision.'),
            $this->check('backend_tests', 'Backend acceptance tests pass.', $verified, $source,
                $verified ? 'Backend test command passed in the isolated verifier.' : 'Backend tests are not verified for this revision.'),
            $this->check('frontend_quality', 'Type checks, tests, and production build pass.', $verified, $source,
                $verified ? 'Frontend typecheck, tests, and build passed in the isolated verifier.' : 'Frontend verification is incomplete for this revision.'),
            [
                'id' => 'isolated_application_start', 'requirement' => 'The application starts and a business workflow is exercised.',
                'status' => $preview?->status === 'active' ? 'PASS' : ($preview?->status === 'failed' ? 'FAIL' : 'NOT RUN'),
                'verification' => 'Provision an isolated preview for this exact source SHA and exercise the approved workflow.',
                'evidence' => $preview ? "Preview {$preview->id} status: {$preview->status}." : 'No preview execution is recorded for this source revision.',
                'artifact_revision' => $source->sha256,
            ],
            [
                'id' => 'bilingual_documents', 'requirement' => 'Khmer and English project documents match the approved implementation.',
                'status' => 'NOT RUN',
                'verification' => 'Render and visually inspect Khmer and English PDF/DOCX artifacts for this snapshot.',
                'evidence' => $documentLanguages === ['en', 'km']
                    ? 'Both language artifacts are bundled; visual inspection evidence is not recorded.'
                    : 'Both Khmer and English document artifacts are not bundled.',
                'artifact_revision' => $source->sha256,
            ],
            [
                'id' => 'portable_export_reinstall', 'requirement' => 'The downloaded source ZIP installs and runs independently.',
                'status' => 'NOT RUN', 'verification' => 'Install this export in a second clean isolated environment and exercise it.',
                'evidence' => 'Export construction passed, but independent reinstall evidence is not recorded.',
                'artifact_revision' => $source->sha256,
            ],
        ];

        $capabilityDecisions = [];
        $rawCapabilities = $configuration['capabilities'] ?? null;
        if (is_array($rawCapabilities)) {
            foreach ($rawCapabilities as $decision) {
                if (is_array($decision)) {
                    $capabilityDecisions[] = $decision;
                }
            }
        }
        $capabilities = collect($capabilityDecisions)->map(function (array $decision) use ($verified, $source): array {
            $state = $decision['state'] ?? 'blocked';
            $references = is_array($decision['requirement_references'] ?? null) ? $decision['requirement_references'] : [];
            $status = match ($state) {
                'enabled' => $verified ? 'PASS' : 'NOT RUN',
                'not_applicable' => 'NOT APPLICABLE',
                'unsupported', 'blocked' => $references === [] && $state === 'unsupported' ? 'NOT APPLICABLE' : 'BLOCKED',
                default => 'BLOCKED',
            };

            return [
                'name' => $decision['name'] ?? 'unknown', 'decision' => $state, 'status' => $status,
                'reason' => $decision['reason'] ?? 'No reason recorded.', 'requirement_references' => $references,
                'artifact_revision' => $source->sha256,
            ];
        })->values()->all();

        return [
            'schema_version' => '1.0.0',
            'standard_profile' => $profile,
            'preset' => ['id' => $run->preset_id, 'version' => $run->preset_version],
            'generation_run_id' => $run->id,
            'specification_snapshot_id' => $run->specification_snapshot_id,
            'generation_configuration_hash' => $run->manifest['generation_configuration_hash'] ?? null,
            'artifact_revision' => $source->sha256,
            'overall_status' => collect($checks)->contains(fn (array $check): bool => in_array($check['status'], ['FAIL', 'BLOCKED'], true))
                ? 'FAIL'
                : (collect($checks)->contains(fn (array $check): bool => $check['status'] === 'NOT RUN') ? 'NOT RUN' : 'PASS'),
            'checks' => $checks,
            'capabilities' => $capabilities,
            'approved_deviations' => is_array($configuration['approved_deviations'] ?? null) ? $configuration['approved_deviations'] : [],
            'unresolved_limitations' => collect($checks)->whereIn('status', ['FAIL', 'BLOCKED', 'NOT RUN'])->pluck('id')->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function check(string $id, string $requirement, bool $passed, GenerationArtifact $source, string $evidence): array
    {
        return [
            'id' => $id, 'requirement' => $requirement, 'status' => $passed ? 'PASS' : 'NOT RUN',
            'verification' => $id, 'evidence' => $evidence, 'artifact_revision' => $source->sha256,
        ];
    }

    /** @param array<string, mixed> $report */
    public function markdown(array $report): string
    {
        $lines = [
            '# TOR2Build conformance report', '',
            "Overall status: **{$report['overall_status']}**",
            "Artifact revision: `{$report['artifact_revision']}`", '',
            '| Check | Status | Evidence |', '|---|---|---|',
        ];
        foreach ($report['checks'] as $check) {
            $evidence = str_replace('|', '\\|', (string) $check['evidence']);
            $lines[] = "| {$check['id']} | {$check['status']} | {$evidence} |";
        }
        $lines[] = '';
        $lines[] = 'This report distinguishes verified results from configuration, pending checks, and human acceptance.';

        return implode("\n", $lines)."\n";
    }
}
