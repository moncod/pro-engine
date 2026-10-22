<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Ai\ContextualAssistant;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Operations\UsageLedger;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\UsageReservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ContextualAssistantController extends Controller
{
    public function __construct(
        private readonly WorkspaceAuthorizer $authorizer,
        private readonly ContextualAssistant $assistant,
        private readonly UsageLedger $usage,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $data = $request->validate([
            'action' => ['required', 'in:explain,find_missing,improve_wording'],
            'language' => ['required', 'in:en,km'],
            'question' => ['nullable', 'string', 'max:1000'],
            'requirement_id' => ['nullable', 'uuid'],
        ]);
        if ($data['action'] === 'improve_wording' && empty($data['requirement_id'])) {
            throw ValidationException::withMessages([
                'requirement_id' => ['Select a requirement before requesting a wording proposal.'],
            ]);
        }

        $requestId = (string) Str::uuid();
        $reservation = null;
        try {
            $reservation = $this->usage->reserve($project, 'contextual_assistance', $requestId,
                'contextual-assistance:'.$requestId, ['model_input_tokens' => 12000, 'model_output_tokens' => 2500]);
            $result = $this->assistant->respond($project, (int) $request->user()->id, $data['action'], $data['language'], $data['question'] ?? null, $data['requirement_id'] ?? null);
            $known = $result['input_tokens'] !== null && $result['output_tokens'] !== null;
            $this->usage->reconcile($reservation, 'contextual-assistance:'.$requestId.':final',
                ['model_input_tokens' => $result['input_tokens'] ?? 0, 'model_output_tokens' => $result['output_tokens'] ?? 0],
                $known ? 'measured' : 'unknown', ['provider' => 'openai', 'usage_source' => $known ? 'provider_reported' : 'conservative_reservation']);
            $this->audit->record($project->workspace_id, $project->id, $request->user(), 'assistant.response_generated',
                'project', $project->id, ['action' => $data['action'], 'language' => $data['language'],
                    'requirement_id' => $data['requirement_id'] ?? null, 'has_proposed_change' => $result['output']['proposed_change'] !== null], $request);

            return response()->json(['data' => $result['output'], 'meta' => ['request_id' => $requestId,
                'cost_status' => $known ? 'measured' : 'unknown']]);
        } catch (Throwable $exception) {
            if ($reservation instanceof UsageReservation && $reservation->fresh()->status === 'active') {
                $this->usage->reconcile($reservation, 'contextual-assistance:'.$requestId.':final', [], 'unknown',
                    ['provider' => 'openai', 'usage_source' => 'failed_request_pending_provider_reconciliation']);
            }
            throw $exception;
        }
    }
}
