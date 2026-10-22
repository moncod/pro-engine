<?php

namespace App\Domain\Operations;

use App\Models\ArtifactVersion;
use App\Models\DocumentArtifact;
use App\Models\GenerationArtifact;
use App\Models\GenerationRun;
use App\Models\Operation;
use App\Models\Project;
use App\Models\RetentionPolicy;
use App\Models\SourceVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

final class RetentionEnforcer
{
    /** @return array{status: string, expired: int, bytes_deleted: int} */
    public function apply(RetentionPolicy $policy, bool $execute, int $limit = 100): array
    {
        $project = Project::query()->findOrFail($policy->project_id);
        if (Operation::query()->where('project_id', $project->id)->whereIn('status', ['queued', 'processing'])->exists()
            || GenerationRun::query()->where('project_id', $project->id)->whereIn('status', ['planned', 'running', 'waiting'])->exists()) {
            return ['status' => 'blocked_active_jobs', 'expired' => 0, 'bytes_deleted' => 0];
        }

        $targets = [
            [SourceVersion::class, 'original_uploads'],
            [ArtifactVersion::class, 'generated_archives'],
            [DocumentArtifact::class, 'document_versions'],
            [GenerationArtifact::class, 'generated_archives'],
        ];
        $expired = 0;
        $bytes = 0;
        foreach ($targets as [$model, $category]) {
            $days = (int) ($policy->retention_days[$category] ?? 365);
            $query = $model::query()->where('created_at', '<=', now()->subDays($days))->limit($limit);
            if ($model === GenerationArtifact::class) {
                $query->whereHas('run', fn ($run) => $run->where('project_id', $project->id));
            } else {
                $query->where('project_id', $project->id);
            }
            foreach ($query->get() as $record) {
                $expired++;
                if ($execute) {
                    $bytes += $this->expire($record);
                }
            }
        }

        return ['status' => $execute ? 'executed' : 'dry_run', 'expired' => $expired, 'bytes_deleted' => $bytes];
    }

    private function expire(Model $record): int
    {
        $storageKey = $record->getAttribute('storage_key');
        $key = is_string($storageKey) ? $storageKey : '';
        $bytes = $key !== '' && Storage::disk('private')->exists($key) ? Storage::disk('private')->size($key) : 0;
        if ($key !== '') {
            Storage::disk('private')->delete($key);
        }
        $record->forceFill(['status' => 'expired', 'expires_at' => now()])->save();

        return $bytes;
    }
}
