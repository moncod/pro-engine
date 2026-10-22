<?php

namespace App\Domain\Audit;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Http\Request;

final class AuditRecorder
{
    private const FORBIDDEN_KEYS = ['password', 'token', 'secret', 'body', 'document', 'content'];

    /** @param array<string, mixed> $metadata */
    public function record(string $workspaceId, ?string $projectId, ?User $actor, string $event, string $subjectType, string $subjectId, array $metadata = [], ?Request $request = null): AuditEvent
    {
        $safeMetadata = array_diff_key($metadata, array_flip(self::FORBIDDEN_KEYS));

        return AuditEvent::query()->create([
            'workspace_id' => $workspaceId, 'project_id' => $projectId, 'actor_id' => $actor?->id,
            'event' => $event, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'metadata' => $safeMetadata, 'request_id' => $request?->attributes->get('request_id'),
        ]);
    }
}
