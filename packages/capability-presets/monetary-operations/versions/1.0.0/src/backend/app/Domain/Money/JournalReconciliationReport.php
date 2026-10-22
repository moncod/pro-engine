<?php

namespace App\Domain\Money;

use App\Models\FinancialJournal;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class JournalReconciliationReport
{
    /**
     * @return array{as_of: string, currency: string, accounts: array<string, string>, net: string, reconciled: bool, late_reversals: list<array{id: string, original_id: string, original_date: string, reversal_date: string}>}
     */
    public function asOf(string $businessDate, string $currency): array
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $businessDate);
        if ($date === null || $date->format('Y-m-d') !== $businessDate || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('The reconciliation date or currency is invalid.');
        }

        $zero = fn (): ExactMoney => ExactMoney::of('0', $currency, 2, 'half_up');
        $accounts = [];
        $net = $zero();
        $journals = FinancialJournal::query()
            ->with(['lines', 'reversedJournal'])
            ->where('status', 'posted')
            ->where('currency', $currency)
            ->whereDate('business_date', '<=', $businessDate)
            ->orderBy('business_date')->orderBy('id')->get();

        foreach ($journals as $journal) {
            foreach ($journal->lines as $line) {
                $movement = ExactMoney::of((string) $line->debit, $currency, 2, 'half_up')
                    ->minus(ExactMoney::of((string) $line->credit, $currency, 2, 'half_up'));
                $accounts[$line->account_code] = ($accounts[$line->account_code] ?? $zero())->plus($movement);
                $net = $net->plus($movement);
            }
        }
        ksort($accounts, SORT_STRING);
        $lateReversals = array_values($journals
            ->filter(fn (FinancialJournal $journal): bool => $journal->reversal_of_id !== null
                && (string) $journal->getRawOriginal('business_date') === $businessDate
                && $journal->reversedJournal !== null
                && (string) $journal->reversedJournal->getRawOriginal('business_date') < $businessDate)
            ->map(fn (FinancialJournal $journal): array => [
                'id' => $journal->id,
                'original_id' => (string) $journal->reversal_of_id,
                'original_date' => (string) $journal->reversedJournal?->getRawOriginal('business_date'),
                'reversal_date' => (string) $journal->getRawOriginal('business_date'),
            ])->all());

        return [
            'as_of' => $businessDate,
            'currency' => $currency,
            'accounts' => collect($accounts)->map(fn (ExactMoney $amount): string => $amount->decimal())->all(),
            'net' => $net->decimal(),
            'reconciled' => $net->decimal() === '0.00',
            'late_reversals' => $lateReversals,
        ];
    }
}
