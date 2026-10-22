<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Asset extends Model
{
    use HasUuids;

    protected $fillable = ['province_id', 'asset_code', 'name', 'description', 'acquired_on'];

    protected function casts(): array
    {
        return ['acquired_on' => 'date'];
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }
}
