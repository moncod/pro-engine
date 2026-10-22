<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property string $id
 * @property string $journal_id
 * @property int $line_number
 * @property string $account_code
 * @property string $debit
 * @property string $credit
 */
final class FinancialJournalLine extends Model
{
    use HasUuids;

    protected $fillable = ['journal_id', 'line_number', 'account_code', 'debit', 'credit'];

    /** @return BelongsTo<FinancialJournal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(FinancialJournal::class, 'journal_id');
    }

    protected static function booted(): void
    {
        $immutable = function (self $line): void {
            if ($line->journal()->where('status', 'posted')->exists()) {
                throw new LogicException('Posted journal lines are immutable.');
            }
        };
        self::updating($immutable);
        self::deleting($immutable);
    }
}
