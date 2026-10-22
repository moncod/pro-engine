<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $generation_run_id
 * @property string $key
 * @property string $stage
 * @property string $status
 * @property string|null $active_attempt_id
 * @property list<string> $depends_on
 * @property list<string> $requirement_ids
 * @property array<int, mixed> $input_artifacts
 * @property list<string> $permitted_paths
 * @property list<string> $allowed_tools
 * @property list<string> $expected_outputs
 * @property list<string> $acceptance_criteria
 * @property int $step_budget
 * @property int $time_budget_seconds
 * @property int $token_budget
 */
final class GenerationTask extends Model
{
    use HasUuids;

    protected $fillable = ['generation_run_id', 'key', 'stage', 'status', 'active_attempt_id', 'depends_on', 'requirement_ids', 'input_artifacts', 'permitted_paths', 'allowed_tools', 'expected_outputs', 'acceptance_criteria', 'step_budget', 'time_budget_seconds', 'token_budget', 'position'];

    protected function casts(): array
    {
        return ['depends_on' => 'array', 'requirement_ids' => 'array', 'input_artifacts' => 'array', 'permitted_paths' => 'array', 'allowed_tools' => 'array', 'expected_outputs' => 'array', 'acceptance_criteria' => 'array'];
    }

    /** @return HasMany<GenerationAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(GenerationAttempt::class);
    }

    /** @return BelongsTo<GenerationRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(GenerationRun::class, 'generation_run_id');
    }
}
