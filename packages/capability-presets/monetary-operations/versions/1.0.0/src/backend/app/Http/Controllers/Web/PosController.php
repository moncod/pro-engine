<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PosController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->can('pos.operate'), 403);

        return Inertia::render('Pos/Index');
    }
}
