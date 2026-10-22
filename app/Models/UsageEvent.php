<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class UsageEvent extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'project_id', 'usage_reservation_id', 'source_type', 'source_id', 'deduplication_key', 'measurement_status', 'model_input_tokens', 'model_output_tokens', 'extraction_units', 'sandbox_seconds', 'stored_bytes', 'provider_metadata'];

    protected function casts(): array
    {
        return ['provider_metadata' => 'array'];
    }
}
