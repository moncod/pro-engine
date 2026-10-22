<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PosOperation extends Model
{
    use HasUuids;

    protected $fillable = [
        'operation_type',
        'related_operation_id',
        'currency',
        'amount',
    ];

    /** @return BelongsTo<PosOperation, $this> */
    public function relatedOperation(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_operation_id');
    }
}
