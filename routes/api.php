<?php

use App\Http\Controllers\Api\AiExtractionController;
use App\Http\Controllers\Api\ArtifactDownloadController;
use App\Http\Controllers\Api\ContextualAssistantController;
use App\Http\Controllers\Api\DocumentSetController;
use App\Http\Controllers\Api\GenerationRunController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OperationsController;
use App\Http\Controllers\Api\PresetController;
use App\Http\Controllers\Api\ProjectActivityController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectSpecController;
use App\Http\Controllers\Api\RegenerationController;
use App\Http\Controllers\Api\SourceDocumentController;
use App\Http\Controllers\Api\WorkspaceMembershipController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health/live', [HealthController::class, 'live']);
Route::get('/health/ready', [HealthController::class, 'ready']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::put('/notifications/read', [NotificationController::class, 'readAll']);
    Route::put('/notifications/{notification}/read', [NotificationController::class, 'read']);
    Route::get('/user', function (Request $request) {
        $rolesByWorkspace = DB::table('workspace_memberships')->where('user_id', $request->user()->id)->pluck('roles', 'workspace_id');
        $workspaces = $request->user()->workspaces()->get(['workspaces.id', 'workspaces.name'])
            ->map(function ($workspace) use ($rolesByWorkspace): array {
                $roles = json_decode((string) $rolesByWorkspace->get($workspace->id), true, 512, JSON_THROW_ON_ERROR);

                return ['id' => $workspace->id, 'name' => $workspace->name,
                    'roles' => is_array($roles) ? array_values($roles) : []];
            });

        return response()->json(['data' => ['user' => $request->user(), 'workspaces' => $workspaces]]);
    });
    Route::get('/projects', [ProjectController::class, 'index']);
    Route::post('/projects', [ProjectController::class, 'store']);
    Route::put('/projects/{project}', [ProjectController::class, 'update']);
    Route::post('/projects/{project}/archive', [ProjectController::class, 'archive']);
    Route::post('/projects/{project}/restore', [ProjectController::class, 'restore']);
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy']);
    Route::get('/projects/{project}/activity', ProjectActivityController::class);
    Route::post('/projects/{project}/assistant', ContextualAssistantController::class);
    Route::get('/projects/{project}/requirements', [ProjectSpecController::class, 'requirements']);
    Route::get('/projects/{project}/spec-draft', [ProjectSpecController::class, 'draft']);
    Route::put('/projects/{project}/spec-draft', [ProjectSpecController::class, 'updateDraft']);
    Route::get('/projects/{project}/operations/usage', [OperationsController::class, 'usage']);
    Route::get('/projects/{project}/operations/metrics', [OperationsController::class, 'metrics']);
    Route::put('/projects/{project}/operations/retention', [OperationsController::class, 'retention']);
    Route::post('/projects/{project}/operations/deletion-requests', [OperationsController::class, 'requestDeletion']);
    Route::post('/projects/{project}/impact-analyses', [RegenerationController::class, 'impact']);
    Route::post('/projects/{project}/regeneration-runs', [RegenerationController::class, 'store']);
    Route::get('/projects/{project}/regeneration-runs', [RegenerationController::class, 'index']);
    Route::get('/projects/{project}/regeneration-runs/{regenerationRun}', [RegenerationController::class, 'show']);
    Route::post('/projects/{project}/regeneration-runs/{regenerationRun}/verify', [RegenerationController::class, 'verify']);
    Route::get('/projects/{project}/regeneration-runs/{regenerationRun}/file', [RegenerationController::class, 'file']);
    Route::put('/projects/{project}/regeneration-runs/{regenerationRun}/conflicts/{conflict}', [RegenerationController::class, 'resolve']);
    Route::get('/projects/{project}/presets', [PresetController::class, 'index']);
    Route::get('/projects/{project}/generation-runs', [GenerationRunController::class, 'index']);
    Route::post('/projects/{project}/generation-runs', [GenerationRunController::class, 'store']);
    Route::get('/projects/{project}/generation-runs/{generationRun}/source', [GenerationRunController::class, 'source']);
    Route::get('/projects/{project}/generation-runs/{generationRun}/attempts/{attempt}', [GenerationRunController::class, 'attemptLog']);
    Route::post('/projects/{project}/generation-runs/{generationRun}/exports', [GenerationRunController::class, 'export']);
    Route::post('/projects/{project}/generation-runs/{generationRun}/imports', [GenerationRunController::class, 'import']);
    Route::post('/projects/{project}/generation-runs/{generationRun}/cancel', [GenerationRunController::class, 'cancel']);
    Route::post('/projects/{project}/generation-runs/{generationRun}/retry', [GenerationRunController::class, 'retry']);
    Route::post('/projects/{project}/generation-runs/{generationRun}/preview', [GenerationRunController::class, 'startPreview']);
    Route::post('/projects/{project}/generation-runs/{generationRun}/previews/{preview}/stop', [GenerationRunController::class, 'stopPreview']);
    Route::get('/projects/{project}/generation-runs/{generationRun}/artifacts/{artifact}', [GenerationRunController::class, 'download']);
    Route::get('/projects/{project}/document-sets', [DocumentSetController::class, 'index']);
    Route::post('/projects/{project}/document-sets', [DocumentSetController::class, 'store']);
    Route::get('/projects/{project}/document-sets/{documentSet}', [DocumentSetController::class, 'show']);
    Route::get('/projects/{project}/document-sets/{documentSet}/versions', [DocumentSetController::class, 'versions']);
    Route::get('/projects/{project}/document-sets/{documentSet}/versions/{contentVersion}', [DocumentSetController::class, 'version']);
    Route::delete('/projects/{project}/document-sets/{documentSet}', [DocumentSetController::class, 'destroy']);
    Route::put('/projects/{project}/document-sets/{documentSet}/sections', [DocumentSetController::class, 'updateSection']);
    Route::get('/projects/{project}/document-sets/{documentSet}/artifacts/{artifact}', [DocumentSetController::class, 'download']);
    Route::post('/projects/{project}/document-sets/{documentSet}/cancel', [DocumentSetController::class, 'cancel']);
    Route::post('/projects/{project}/document-sets/{documentSet}/retry', [DocumentSetController::class, 'retry']);
    Route::post('/projects/{project}/document-sets/{documentSet}/regenerate', [DocumentSetController::class, 'regenerate']);
    Route::get('/projects/{project}/sources', [SourceDocumentController::class, 'index']);
    Route::post('/projects/{project}/sources', [SourceDocumentController::class, 'store']);
    Route::post('/projects/{project}/source-versions/{version}/ai-extractions', [AiExtractionController::class, 'store']);
    Route::get('/projects/{project}/specification-review', [AiExtractionController::class, 'review']);
    Route::post('/projects/{project}/ai-extractions/{run}/cancel', [AiExtractionController::class, 'cancel']);
    Route::put('/projects/{project}/clarifications/{question}/answer', [AiExtractionController::class, 'answer']);
    Route::put('/projects/{project}/conflicts/{conflict}/resolve', [AiExtractionController::class, 'resolveConflict']);
    Route::get('/projects/{project}/source-versions/{version}/segments', [SourceDocumentController::class, 'segments']);
    Route::get('/projects/{project}/source-versions/{version}/download', [SourceDocumentController::class, 'download']);
    Route::post('/projects/{project}/source-versions/{version}/cancel', [SourceDocumentController::class, 'cancel']);
    Route::post('/projects/{project}/source-versions/{version}/retry', [SourceDocumentController::class, 'retry']);
    Route::put('/projects/{project}/source-segments/{segment}/correction', [SourceDocumentController::class, 'correct']);
    Route::post('/projects/{project}/requirements', [ProjectSpecController::class, 'storeRequirement']);
    Route::put('/projects/{project}/requirements/{requirement}', [ProjectSpecController::class, 'updateRequirement']);
    Route::put('/projects/{project}/document-change-proposals/{proposal}', [ProjectSpecController::class, 'resolveDocumentProposal']);
    Route::post('/projects/{project}/requirement-revisions/{revision}/evidence', [ProjectSpecController::class, 'attachEvidence']);
    Route::post('/projects/{project}/specifications/approve', [ProjectSpecController::class, 'approve']);
    Route::get('/projects/{project}/specifications/{snapshot}/traceability', [ProjectSpecController::class, 'traceability']);
    Route::get('/projects/{project}/artifacts/{artifact}', ArtifactDownloadController::class);
    Route::get('/workspaces/{workspace}/members', [WorkspaceMembershipController::class, 'index']);
    Route::post('/workspaces/{workspace}/members', [WorkspaceMembershipController::class, 'store']);
    Route::delete('/workspaces/{workspace}/members/{member}', [WorkspaceMembershipController::class, 'destroy']);
});
