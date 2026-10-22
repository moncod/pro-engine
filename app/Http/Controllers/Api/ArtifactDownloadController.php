<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Audit\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Models\ArtifactVersion;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArtifactDownloadController extends Controller
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer, private readonly AuditRecorder $audit) {}

    public function __invoke(Request $request, Project $project, ArtifactVersion $artifact): StreamedResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Export);
        abort_unless($artifact->project_id === $project->id && $artifact->workspace_id === $project->workspace_id, 404);
        abort_unless($artifact->status === 'available' && $artifact->storage_key
            && ($artifact->expires_at === null || $artifact->expires_at->isFuture()), 404);
        abort_unless(Storage::disk('private')->exists($artifact->storage_key), 404);
        $this->audit->record($project->workspace_id, $project->id, $request->user(), 'artifact.downloaded', 'artifact_version', $artifact->id, ['kind' => $artifact->kind], $request);

        return Storage::disk('private')->download($artifact->storage_key, basename($artifact->storage_key), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
