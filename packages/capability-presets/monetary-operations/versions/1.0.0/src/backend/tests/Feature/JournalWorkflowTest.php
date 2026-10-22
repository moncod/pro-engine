<?php

use App\Domain\Money\JournalWorkflow;
use Illuminate\Support\Str;

test('balanced journal requires a different checker and posted values are immutable', function (): void {
    $workflow = app(JournalWorkflow::class);
    $maker = (string) Str::uuid();
    $checker = (string) Str::uuid();
    $draft = $workflow->createDraft($maker, '2026-10-20', 'USD', [
        ['account_code' => 'CASH', 'debit' => '10.10', 'credit' => '0'],
        ['account_code' => 'SALES', 'debit' => '0', 'credit' => '10.10'],
    ]);

    expect(fn () => $workflow->approveAndPost($draft->id, $maker))->toThrow(InvalidArgumentException::class);
    $posted = $workflow->approveAndPost($draft->id, $checker);

    expect($posted->status)->toBe('posted')->and($posted->lines)->toHaveCount(2);
    expect(fn () => $posted->lines->firstOrFail()->update(['debit' => '9.10']))->toThrow(LogicException::class);
});

test('reversal is linked balanced immutable and respects the financial close', function (): void {
    $workflow = app(JournalWorkflow::class);
    $draft = $workflow->createDraft((string) Str::uuid(), '2026-10-20', 'USD', [
        ['account_code' => 'CASH', 'debit' => '8.25', 'credit' => '0'],
        ['account_code' => 'SALES', 'debit' => '0', 'credit' => '8.25'],
    ]);
    $posted = $workflow->approveAndPost($draft->id, (string) Str::uuid());
    $workflow->closeThrough('2026-10-20');
    $reversal = $workflow->reverse($posted->id, (string) Str::uuid(), (string) Str::uuid(), '2026-10-21');

    expect($reversal->reversal_of_id)->toBe($posted->id)
        ->and($reversal->lines[0]->debit)->toBe('0.00')
        ->and($reversal->lines[0]->credit)->toBe('8.25')
        ->and($reversal->lines[1]->debit)->toBe('8.25')
        ->and($reversal->lines[1]->credit)->toBe('0.00');
    expect(fn () => $workflow->reverse($posted->id, (string) Str::uuid(), (string) Str::uuid(), '2026-10-22'))
        ->toThrow(InvalidArgumentException::class);
});

test('unbalanced drafts and postings inside a closed period leave no journal', function (): void {
    $workflow = app(JournalWorkflow::class);
    expect(fn () => $workflow->createDraft((string) Str::uuid(), '2026-10-20', 'USD', [
        ['account_code' => 'CASH', 'debit' => '5.00', 'credit' => '0'],
        ['account_code' => 'SALES', 'debit' => '0', 'credit' => '4.99'],
    ]))->toThrow(InvalidArgumentException::class);

    $draft = $workflow->createDraft((string) Str::uuid(), '2026-10-20', 'USD', [
        ['account_code' => 'CASH', 'debit' => '5.00', 'credit' => '0'],
        ['account_code' => 'SALES', 'debit' => '0', 'credit' => '5.00'],
    ]);
    $workflow->closeThrough('2026-10-20');
    expect(fn () => $workflow->approveAndPost($draft->id, (string) Str::uuid()))
        ->toThrow(InvalidArgumentException::class);
    expect($draft->fresh()->status)->toBe('draft');
});
