<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FinancialJournal;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class LedgerController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('ledger.view'), 403);

        return Inertia::render('Ledger/Index', [
            'journals' => FinancialJournal::query()->with('lines')
                ->orderByDesc('business_date')->orderByDesc('created_at')->limit(100)->get(),
            'checkers' => User::permission('ledger.approve')->whereKeyNot($request->user()->id)
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
