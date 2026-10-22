<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => ['user' => $request->user()?->only(['id', 'name', 'email'])],
            'locale' => $request->session()->get('locale', 'en'),
            'flash' => ['success' => fn () => $request->session()->get('success')],
        ];
    }
}
