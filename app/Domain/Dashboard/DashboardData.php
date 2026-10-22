<?php

namespace App\Domain\Dashboard;

use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DashboardData
{
    /**
     * @param  Collection<int, Project>  $projects
     * @return array{projects: Collection<int, Project>, summary: array<string, int>}
     */
    public function forProjects(Collection $projects): array
    {
        $ids = $projects->pluck('id')->all();
        $empty = ['projects_requiring_action' => 0, 'unresolved_clarifications' => 0, 'ready_documents' => 0,
            'stale_outputs' => 0, 'active_generations' => 0, 'failed_generations' => 0, 'verified_applications' => 0];
        if ($ids === []) {
            return ['projects' => $projects, 'summary' => $empty];
        }

        $sources = DB::table('source_versions')->whereIn('project_id', $ids)->get()->groupBy('project_id');
        $requirements = DB::table('requirements')->whereIn('project_id', $ids)->get()->groupBy('project_id');
        $clarifications = DB::table('clarification_questions')->whereIn('project_id', $ids)->whereNull('answered_at')->get()->groupBy('project_id');
        $snapshots = DB::table('specification_snapshots')->whereIn('project_id', $ids)->get()->groupBy('project_id');
        $documents = DB::table('document_sets')->whereIn('project_id', $ids)->whereNull('deleted_at')->get()->groupBy('project_id');
        $staleDocuments = DB::table('document_artifacts')->whereIn('project_id', $ids)->where('status', 'stale')->get()->groupBy('project_id');
        $generations = DB::table('generation_runs')->whereIn('project_id', $ids)->orderByDesc('created_at')->get()->groupBy('project_id');

        $summary = $empty;
        foreach ($projects as $project) {
            $projectSources = $sources->get($project->id, collect());
            $projectRequirements = $requirements->get($project->id, collect());
            $projectClarifications = $clarifications->get($project->id, collect());
            $projectSnapshots = $snapshots->get($project->id, collect());
            $projectDocuments = $documents->get($project->id, collect());
            $projectGenerations = $generations->get($project->id, collect());
            $latestGeneration = $projectGenerations->first();
            $readyDocuments = $projectDocuments->where('status', 'ready')->count();
            $staleOutputs = $staleDocuments->get($project->id, collect())->count();
            $activeGeneration = $projectGenerations->whereIn('status', ['planned', 'queued', 'running', 'processing'])->count();
            $failedGeneration = $projectGenerations->where('status', 'failed')->count();
            $verified = $projectGenerations->where('status', 'completed')->count();
            $nextAction = $this->nextAction(
                $project->status,
                $projectSources->count(), $projectClarifications->count(), $projectSnapshots->count(),
                $projectDocuments, $projectGenerations,
            );

            $project->setAttribute('operational', [
                'source_count' => $projectSources->count(),
                'requirement_count' => $projectRequirements->count(),
                'unresolved_clarifications' => $projectClarifications->count(),
                'specification_version' => (int) $projectSnapshots->max('version'),
                'ready_documents' => $readyDocuments,
                'stale_outputs' => $staleOutputs,
                'latest_generation_status' => $latestGeneration?->status,
                'verified_applications' => $verified,
                'next_action' => $nextAction,
            ]);

            if (! in_array($nextAction['key'], ['verified', 'archived'], true)) {
                $summary['projects_requiring_action']++;
            }
            $summary['unresolved_clarifications'] += $projectClarifications->count();
            $summary['ready_documents'] += $readyDocuments;
            $summary['stale_outputs'] += $staleOutputs;
            $summary['active_generations'] += $activeGeneration;
            $summary['failed_generations'] += $failedGeneration;
            $summary['verified_applications'] += $verified;
        }

        return ['projects' => $projects, 'summary' => $summary];
    }

    /**
     * @param  Collection<int, object>  $documents
     * @param  Collection<int, object>  $generations
     * @return array{key: string, section: string}
     */
    private function nextAction(string $projectStatus, int $sources, int $clarifications, int $snapshots, Collection $documents, Collection $generations): array
    {
        if ($projectStatus === 'archived') {
            return ['key' => 'archived', 'section' => 'settings'];
        }
        if ($sources === 0) {
            return ['key' => 'upload_tor', 'section' => 'source'];
        }
        if ($clarifications > 0) {
            return ['key' => 'resolve_clarifications', 'section' => 'requirements'];
        }
        if ($snapshots === 0) {
            return ['key' => 'approve_specification', 'section' => 'requirements'];
        }
        $activeDocuments = $documents->whereIn('status', ['queued', 'processing']);
        $activeGenerations = $generations->whereIn('status', ['planned', 'queued', 'running', 'processing']);
        if ($activeDocuments->isNotEmpty() || $activeGenerations->isNotEmpty()) {
            return ['key' => 'monitor_progress', 'section' => $activeGenerations->isNotEmpty() ? 'generation' : 'documents'];
        }
        if ($documents->where('status', 'failed')->isNotEmpty()) {
            return ['key' => 'retry_documents', 'section' => 'documents'];
        }
        if ($documents->where('status', 'ready')->isEmpty()) {
            return ['key' => 'generate_documents', 'section' => 'documents'];
        }
        if ($generations->where('status', 'failed')->isNotEmpty() && $generations->where('status', 'completed')->isEmpty()) {
            return ['key' => 'retry_generation', 'section' => 'generation'];
        }
        if ($generations->isEmpty()) {
            return ['key' => 'generate_application', 'section' => 'generation'];
        }
        if ($generations->where('status', 'completed')->isNotEmpty()) {
            return ['key' => 'verified', 'section' => 'generation'];
        }

        return ['key' => 'review_generation', 'section' => 'generation'];
    }
}
