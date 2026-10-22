<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\JournalReconciliationReport;
use App\Domain\Money\JournalWorkflow;
use App\Http\Controllers\Controller;
use App\Models\FinancialJournal;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

final class LedgerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('ledger.view'), 403);

        return response()->json(['data' => FinancialJournal::query()->with('lines')
            ->orderByDesc('business_date')->orderByDesc('created_at')->limit(100)->get()]);
    }

    public function draft(Request $request, JournalWorkflow $workflow): JsonResponse
    {
        abort_unless($request->user()->can('ledger.create'), 403);
        $data = $request->validate([
            'business_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'debit_account' => ['required', 'string', 'regex:/^[A-Z0-9][A-Z0-9._-]{1,39}$/'],
            'credit_account' => ['required', 'string', 'different:debit_account', 'regex:/^[A-Z0-9][A-Z0-9._-]{1,39}$/'],
            'amount' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/'],
        ]);

        return $this->run(fn () => $workflow->createDraft((string) $request->user()->id,
            $data['business_date'], $data['currency'], [
                ['account_code' => $data['debit_account'], 'debit' => $data['amount'], 'credit' => '0'],
                ['account_code' => $data['credit_account'], 'debit' => '0', 'credit' => $data['amount']],
            ]), 201);
    }

    public function approve(Request $request, FinancialJournal $journal, JournalWorkflow $workflow): JsonResponse
    {
        abort_unless($request->user()->can('ledger.approve'), 403);

        return $this->run(fn () => $workflow->approveAndPost($journal->id, (string) $request->user()->id));
    }

    public function reverse(Request $request, FinancialJournal $journal, JournalWorkflow $workflow): JsonResponse
    {
        abort_unless($request->user()->can('ledger.reverse'), 403);
        $data = $request->validate([
            'checker_id' => ['required', 'uuid', 'different:maker_id', Rule::exists('users', 'id')],
            'business_date' => ['required', 'date_format:Y-m-d'],
        ]);
        $checker = User::query()->find($data['checker_id']);
        abort_unless($checker instanceof User, 422, 'A different authorized checker is required.');
        abort_unless($checker->can('ledger.approve') && $checker->id !== $request->user()->id, 422,
            'A different authorized checker is required.');

        return $this->run(fn () => $workflow->reverse($journal->id, (string) $request->user()->id,
            (string) $checker->id, $data['business_date']), 201);
    }

    public function close(Request $request, JournalWorkflow $workflow): JsonResponse
    {
        abort_unless($request->user()->can('ledger.close'), 403);
        $data = $request->validate(['business_date' => ['required', 'date_format:Y-m-d']]);

        return $this->run(function () use ($workflow, $data): array {
            $workflow->closeThrough($data['business_date']);

            return ['closed_through' => $data['business_date']];
        });
    }

    public function reconcile(Request $request, JournalReconciliationReport $report): JsonResponse
    {
        abort_unless($request->user()->can('ledger.view'), 403);
        $data = $request->validate([
            'business_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
        ]);

        return $this->run(fn () => $report->asOf($data['business_date'], $data['currency']));
    }

    /** @param callable(): mixed $operation */
    private function run(callable $operation, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => $operation()], $status);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
