<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $generation_run_id
 * @property string $generation_task_id
 * @property string $generation_attempt_id
 * @property string $kind
 * @property string $storage_key
 * @property string $sha256
 * @property string $status
 * @property array<string, mixed>|null $evidence
 * @property CarbonImmutable|null $expires_at
 */
final class GenerationArtifact extends Model
{
    use HasUuids;

    protected $fillable = ['generation_run_id', 'generation_task_id', 'generation_attempt_id', 'kind', 'storage_key', 'sha256', 'bytes', 'status', 'freshness', 'stale_reason', 'evidence', 'expires_at'];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'stale_reason' => 'array', 'expires_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<GenerationRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(GenerationRun::class, 'generation_run_id');
    }
}
