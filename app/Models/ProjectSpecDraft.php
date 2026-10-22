<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property list<string>|null $objectives
 * @property list<array<string, mixed>>|null $actors
 * @property list<array<string, mixed>>|null $entities
 * @property list<array<string, mixed>>|null $workflows
 * @property list<array<string, mixed>>|null $api_intentions
 * @property array<string, mixed>|null $stack
 */
final class ProjectSpecDraft extends Model
{
    use HasUuids;

    protected $fillable = [
        'workspace_id', 'project_id', 'source_version_id', 'ai_extraction_run_id',
        'overview', 'objectives', 'actors', 'entities', 'workflows', 'api_intentions',
        'stack', 'review_status', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'objectives' => 'array',
            'actors' => 'array',
            'entities' => 'array',
            'workflows' => 'array',
            'api_intentions' => 'array',
            'stack' => 'array',
        ];
    }
}
