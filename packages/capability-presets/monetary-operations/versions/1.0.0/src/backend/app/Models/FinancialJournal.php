<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property string $id
 * @property string $status
 * @property string $currency
 * @property string $maker_id
 * @property string|null $checker_id
 * @property string|null $reversal_of_id
 * @property CarbonImmutable $business_date
 */
final class FinancialJournal extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_date', 'currency', 'status', 'maker_id', 'checker_id',
        'posted_at', 'reversal_of_id',
    ];

    protected function casts(): array
    {
        return ['business_date' => 'date', 'posted_at' => 'immutable_datetime'];
    }

    /** @return HasMany<FinancialJournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(FinancialJournalLine::class, 'journal_id')->orderBy('line_number');
    }

    /** @return BelongsTo<FinancialJournal, $this> */
    public function reversedJournal(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    protected static function booted(): void
    {
        self::updating(function (self $journal): void {
            if ($journal->getOriginal('status') === 'posted'
                && $journal->isDirty(['business_date', 'currency', 'maker_id', 'checker_id', 'posted_at', 'reversal_of_id'])) {
                throw new LogicException('Posted journal identity and amounts are immutable.');
            }
        });
        self::deleting(function (self $journal): void {
            if ($journal->status === 'posted') {
                throw new LogicException('Posted journals cannot be deleted.');
            }
        });
    }
}
