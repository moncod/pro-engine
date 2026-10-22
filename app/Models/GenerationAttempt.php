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
 * @property CarbonImmutable|null $lease_expires_at
 * @property list<array<string, mixed>>|null $redacted_log
 * @property array<string, mixed>|null $failure
 */
final class GenerationAttempt extends Model
{
    use HasUuids;

    protected $fillable = ['generation_run_id', 'generation_task_id', 'attempt', 'status', 'provider', 'model', 'codex_thread_id', 'lease_token_hash', 'lease_expires_at', 'heartbeat_at', 'started_at', 'finished_at', 'steps', 'seconds', 'input_tokens', 'output_tokens', 'cost_status', 'redacted_log', 'failure'];

    protected function casts(): array
    {
        return ['lease_expires_at' => 'immutable_datetime', 'heartbeat_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime', 'redacted_log' => 'array', 'failure' => 'array'];
    }

    /** @return BelongsTo<GenerationRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(GenerationRun::class, 'generation_run_id');
    }
}
