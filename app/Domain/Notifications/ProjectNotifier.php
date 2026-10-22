<?php

namespace App\Domain\Notifications;

use App\Models\ProjectNotification;
use Illuminate\Support\Facades\DB;

final class ProjectNotifier
{
    /** @param array<string, mixed> $data */
    public function notify(int $userId, string $workspaceId, string $projectId, string $type, string $titleKey, string $messageKey, string $dedupeKey, array $data = []): void
    {
        ProjectNotification::query()->firstOrCreate(
            ['dedupe_key' => $dedupeKey, 'user_id' => $userId],
            ['workspace_id' => $workspaceId, 'project_id' => $projectId, 'type' => $type,
                'title_key' => $titleKey, 'message_key' => $messageKey, 'data' => $data],
        );
    }

    /** @param array<string, mixed> $data */
    public function notifyReviewers(string $workspaceId, string $projectId, int $initiatedBy, string $type, string $titleKey, string $messageKey, string $dedupeKey, array $data = []): void
    {
        $reviewers = DB::table('workspace_memberships')->where('workspace_id', $workspaceId)
            ->get(['user_id', 'roles'])->filter(function (object $membership): bool {
                $roles = json_decode((string) $membership->roles, true);

                return is_array($roles) && (in_array('reviewer', $roles, true) || in_array('owner', $roles, true));
            })->pluck('user_id')->map(fn ($id): int => (int) $id)->push($initiatedBy)->unique();

        foreach ($reviewers as $userId) {
            $this->notify($userId, $workspaceId, $projectId, $type, $titleKey, $messageKey, $dedupeKey.':'.$userId, $data);
        }
    }
}
