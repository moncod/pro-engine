<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property array<string, mixed> $content */
class DocumentContentVersion extends Model
{
    use HasUuids;

    protected $fillable = ['document_set_id', 'version', 'origin', 'edit_kind', 'content', 'content_hash', 'created_by'];

    protected function casts(): array
    {
        return ['content' => 'array'];
    }
}
