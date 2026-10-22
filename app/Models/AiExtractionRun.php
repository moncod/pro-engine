<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiExtractionRun extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'source_version_id', 'initiated_by', 'provider', 'model', 'prompt_version', 'schema_version', 'status', 'idempotency_key', 'input_token_budget', 'output_token_budget', 'input_tokens', 'output_tokens', 'cost_status', 'failure', 'started_at', 'finished_at', 'published_at'];

    protected function casts(): array
    {
        return ['failure' => 'array', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime'];
    }
}
