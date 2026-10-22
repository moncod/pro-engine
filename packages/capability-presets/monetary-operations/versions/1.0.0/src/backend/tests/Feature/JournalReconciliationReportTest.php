<?php

use App\Domain\Money\JournalReconciliationReport;
use App\Domain\Money\JournalWorkflow;
use Illuminate\Support\Str;

test('as-of reconciliation keeps original balances until a later-day reversal', function (): void {
    $workflow = app(JournalWorkflow::class);
    $draft = $workflow->createDraft((string) Str::uuid(), '2026-10-20', 'USD', [
        ['account_code' => 'CASH', 'debit' => '8.25', 'credit' => '0'],
        ['account_code' => 'SALES', 'debit' => '0', 'credit' => '8.25'],
    ]);
    $posted = $workflow->approveAndPost($draft->id, (string) Str::uuid());
    $before = app(JournalReconciliationReport::class)->asOf('2026-10-20', 'USD');
    $reversal = $workflow->reverse($posted->id, (string) Str::uuid(), (string) Str::uuid(), '2026-10-21');
    $after = app(JournalReconciliationReport::class)->asOf('2026-10-21', 'USD');

    expect($before)->toMatchArray([
        'accounts' => ['CASH' => '8.25', 'SALES' => '-8.25'], 'net' => '0.00',
        'reconciled' => true, 'late_reversals' => [],
    ])->and($after)->toMatchArray([
        'accounts' => ['CASH' => '0.00', 'SALES' => '0.00'], 'net' => '0.00', 'reconciled' => true,
        'late_reversals' => [[
            'id' => $reversal->id, 'original_id' => $posted->id,
            'original_date' => '2026-10-20', 'reversal_date' => '2026-10-21',
        ]],
    ]);
});
