<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePrivilegedMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && $user->hasRole('admin') && $user->mfa_confirmed_at === null) {
            return redirect()->route('mfa.setup');
        }

        return $next($request);
    }
}
