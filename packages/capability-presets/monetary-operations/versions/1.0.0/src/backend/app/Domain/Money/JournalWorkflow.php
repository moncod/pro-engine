<?php

namespace App\Domain\Money;

use App\Models\FinancialJournal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class JournalWorkflow
{
    /**
     * @param  list<array{account_code: string, debit: string, credit: string}>  $lines
     */
    public function createDraft(string $makerId, string $businessDate, string $currency, array $lines): FinancialJournal
    {
        $date = $this->date($businessDate);
        $this->principal($makerId);
        $normalized = $this->balancedLines($currency, $lines);

        return DB::transaction(function () use ($makerId, $date, $currency, $normalized): FinancialJournal {
            $journal = FinancialJournal::query()->create([
                'business_date' => $date, 'currency' => $currency, 'status' => 'draft', 'maker_id' => $makerId,
            ]);
            foreach ($normalized as $index => $line) {
                $journal->lines()->create([...$line, 'line_number' => $index + 1]);
            }

            return $journal->load('lines');
        });
    }

    public function approveAndPost(string $journalId, string $checkerId): FinancialJournal
    {
        $this->principal($checkerId);

        return DB::transaction(function () use ($journalId, $checkerId): FinancialJournal {
            $journal = FinancialJournal::query()->lockForUpdate()->findOrFail($journalId);
            if ($journal->status !== 'draft' || $journal->maker_id === $checkerId) {
                throw new InvalidArgumentException('A different checker must approve a draft journal.');
            }
            $this->assertOpen((string) $journal->getRawOriginal('business_date'));
            $journal->forceFill(['status' => 'posted', 'checker_id' => $checkerId, 'posted_at' => now()])->save();

            return $journal->fresh(['lines']);
        });
    }

    public function reverse(string $journalId, string $makerId, string $checkerId, string $businessDate): FinancialJournal
    {
        $this->principal($makerId);
        $this->principal($checkerId);
        if ($makerId === $checkerId) {
            throw new InvalidArgumentException('A reversal maker cannot approve their own reversal.');
        }
        $date = $this->date($businessDate);

        return DB::transaction(function () use ($journalId, $makerId, $checkerId, $date): FinancialJournal {
            $original = FinancialJournal::query()->with('lines')->lockForUpdate()->findOrFail($journalId);
            if ($original->status !== 'posted' || $original->reversal_of_id !== null
                || FinancialJournal::query()->where('reversal_of_id', $original->id)->exists()) {
                throw new InvalidArgumentException('Only an unreversed posted journal can be reversed.');
            }
            if ($date->isBefore($original->business_date)) {
                throw new InvalidArgumentException('A reversal cannot predate its original journal.');
            }
            $this->assertOpen($date->format('Y-m-d'));
            $reversal = FinancialJournal::query()->create([
                'business_date' => $date, 'currency' => $original->currency, 'status' => 'posted',
                'maker_id' => $makerId, 'checker_id' => $checkerId, 'posted_at' => now(),
                'reversal_of_id' => $original->id,
            ]);
            foreach ($original->lines as $line) {
                $reversal->lines()->create([
                    'line_number' => $line->line_number, 'account_code' => $line->account_code,
                    'debit' => (string) $line->credit, 'credit' => (string) $line->debit,
                ]);
            }

            return $reversal->load('lines');
        });
    }

    public function closeThrough(string $businessDate): void
    {
        $date = $this->date($businessDate);
        DB::table('financial_closures')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'closed_through' => $date->format('Y-m-d'), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param list<array{account_code: string, debit: string, credit: string}> $lines
     * @return list<array{account_code: string, debit: string, credit: string}>
     */
    private function balancedLines(string $currency, array $lines): array
    {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('A journal requires at least two lines.');
        }
        $debits = ExactMoney::of('0', $currency, 2, 'half_up');
        $credits = ExactMoney::of('0', $currency, 2, 'half_up');
        $normalized = [];
        foreach ($lines as $line) {
            if (preg_match('/^[A-Z0-9][A-Z0-9._-]{1,39}$/', $line['account_code']) !== 1) {
                throw new InvalidArgumentException('A journal account code is invalid.');
            }
            $debit = ExactMoney::of($line['debit'], $currency, 2, 'half_up');
            $credit = ExactMoney::of($line['credit'], $currency, 2, 'half_up');
            $debitPositive = $debit->decimal() !== '0.00';
            $creditPositive = $credit->decimal() !== '0.00';
            if ($debitPositive === $creditPositive || str_starts_with($debit->decimal(), '-') || str_starts_with($credit->decimal(), '-')) {
                throw new InvalidArgumentException('Each journal line requires exactly one positive side.');
            }
            $debits = $debits->plus($debit);
            $credits = $credits->plus($credit);
            $normalized[] = ['account_code' => $line['account_code'], 'debit' => $debit->decimal(), 'credit' => $credit->decimal()];
        }
        if ($debits->decimal() !== $credits->decimal()) {
            throw new InvalidArgumentException('Journal debits and credits must balance exactly.');
        }

        return $normalized;
    }

    private function assertOpen(string $businessDate): void
    {
        $closedThrough = DB::table('financial_closures')->max('closed_through');
        if (is_string($closedThrough) && $businessDate <= $closedThrough) {
            throw new InvalidArgumentException('The financial period is closed.');
        }
    }

    private function principal(string $id): void
    {
        if (! Str::isUuid($id)) {
            throw new InvalidArgumentException('The financial principal identifier is invalid.');
        }
    }

    private function date(string $date): CarbonImmutable
    {
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === null || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('The business date is invalid.');
        }

        return $parsed;
    }
}
