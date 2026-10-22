<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Ai\AiExtractionDispatcher;
use App\Domain\Ai\AiExtractionProvider;
use App\Domain\Audit\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Models\AiExtractionRun;
use App\Models\ClarificationQuestion;
use App\Models\Decision;
use App\Models\Operation;
use App\Models\Project;
use App\Models\SourceVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AiExtractionController extends Controller
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer, private readonly AuditRecorder $audit) {}

    public function store(
        Request $request,
        Project $project,
        SourceVersion $version,
        AiExtractionProvider $provider,
        AiExtractionDispatcher $dispatcher,
    ): JsonResponse {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        abort_unless($version->project_id === $project->id && $version->workspace_id === $project->workspace_id, 404);
        abort_unless(in_array($version->status, ['ready', 'correction_required'], true), 409);
        $run = $dispatcher->dispatch($project, $version, $request->user(), $provider);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'ai_extraction.requested', 'ai_extraction_run', $run->id,
            ['provider' => $run->provider, 'model' => $run->model], $request);

        return response()->json(['data' => ['run' => $run]], 202);
    }

    public function review(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $questions = ClarificationQuestion::query()->where('project_id', $project->id)->latest()->get();
        $conflicts = DB::table('specification_conflicts')->where('project_id', $project->id)->orderBy('created_at')->get();
        $runs = AiExtractionRun::query()->where('project_id', $project->id)->latest()->get();
        $requiredQuestions = $questions->where('required_for_approval', true)->whereNull('answered_at')->count();
        $mandatoryConflicts = $conflicts->where('mandatory', true)->whereNull('resolved_at')->count();
        $uncovered = DB::table('source_clause_coverage')->where('project_id', $project->id)->where('status', 'needs_review')->count();

        return response()->json(['data' => ['runs' => $runs, 'questions' => $questions, 'conflicts' => $conflicts,
            'readiness' => ['documents' => $requiredQuestions === 0, 'code_generation' => $requiredQuestions === 0 && $mandatoryConflicts === 0 && $uncovered === 0,
                'required_questions' => $requiredQuestions, 'mandatory_conflicts' => $mandatoryConflicts, 'needs_review_segments' => $uncovered]]]);
    }

    public function cancel(Request $request, Project $project, AiExtractionRun $run): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::RequestGeneration);
        abort_unless($run->project_id === $project->id && $run->workspace_id === $project->workspace_id, 404);
        DB::transaction(function () use ($run): void {
            $run->update(['status' => 'cancelled', 'finished_at' => now()]);
            Operation::query()->where('context->ai_extraction_run_id', $run->id)->whereIn('status', ['queued', 'processing'])
                ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
        });

        return response()->json(['data' => ['status' => 'cancelled']]);
    }

    public function answer(Request $request, Project $project, ClarificationQuestion $question): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::EditDraft);
        abort_unless($question->project_id === $project->id && $question->workspace_id === $project->workspace_id, 404);
        $data = $request->validate(['answer' => ['required', 'string', 'max:10000']]);
        $question->update(['answer' => $data['answer'], 'answered_by' => $request->user()->id, 'answered_at' => now()]);
        Project::query()->whereKey($project->id)->increment('draft_version');
        $decision = Decision::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
            'kind' => 'clarification_answer', 'decision' => $data['answer'],
            'rationale' => 'Answers clarification '.$question->id.'; impacted items: '.json_encode($question->impacted_items), 'decided_by' => $request->user()->id]);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'clarification.answered', 'clarification_question', $question->id,
            ['decision_id' => $decision->id, 'impacted_items' => $question->impacted_items], $request);

        return response()->json(['data' => $question->fresh()]);
    }

    public function resolveConflict(Request $request, Project $project, string $conflict): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::ReviewSpecification);
        $data = $request->validate(['decision' => ['required', 'string', 'max:10000'], 'rationale' => ['required', 'string', 'max:10000']]);
        $row = DB::table('specification_conflicts')->where('project_id', $project->id)->where('workspace_id', $project->workspace_id)->where('id', $conflict)->first();
        abort_unless($row !== null, 404);
        $decision = Decision::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
            'kind' => 'approved_deviation', 'decision' => $data['decision'], 'rationale' => $data['rationale'], 'decided_by' => $request->user()->id]);
        DB::table('specification_conflicts')->where('id', $conflict)->update(['decision_id' => $decision->id, 'resolved_at' => now(), 'updated_at' => now()]);
        Project::query()->whereKey($project->id)->increment('draft_version');

        return response()->json(['data' => ['conflict_id' => $conflict, 'decision' => $decision]]);
    }
}
