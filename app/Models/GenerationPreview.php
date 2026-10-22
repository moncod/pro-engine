<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $project_id
 * @property string $generation_run_id
 * @property string $generation_artifact_id
 * @property string $status
 * @property string|null $url
 * @property string|null $access_token
 * @property array{email:string,password:string}|null $credentials
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $stopped_at
 */
final class GenerationPreview extends Model
{
    use HasUuids;

    protected $fillable = [
        'workspace_id', 'project_id', 'generation_run_id', 'generation_artifact_id', 'created_by', 'status',
        'url', 'access_token', 'credentials', 'source_sha256', 'expires_at', 'stopped_at', 'failure',
    ];

    protected function casts(): array
    {
        return [
            'url' => 'encrypted',
            'access_token' => 'encrypted',
            'credentials' => 'encrypted:array',
            'expires_at' => 'immutable_datetime',
            'stopped_at' => 'immutable_datetime',
            'failure' => 'array',
        ];
    }

    /** @return BelongsTo<GenerationRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(GenerationRun::class, 'generation_run_id');
    }
}
