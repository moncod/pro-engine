<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProjectActivityController extends Controller
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer) {}

    public function __invoke(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $limit = max(10, min(50, $request->integer('limit', 25)));
        $events = AuditEvent::query()
            ->where('project_id', $project->id)
            ->with('actor:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($limit)
            ->through(fn (AuditEvent $event): array => [
                'id' => $event->id,
                'event' => $event->event,
                'subject_type' => $event->subject_type,
                'subject_id' => $event->subject_id,
                'metadata' => $event->metadata,
                'actor' => $event->actor ? ['id' => $event->actor->id, 'name' => $event->actor->name] : null,
                'created_at' => $event->created_at,
            ]);

        return response()->json(['data' => $events->items(), 'meta' => [
            'next_cursor' => $events->nextCursor()?->encode(),
            'per_page' => $events->perPage(),
        ]]);
    }
}
