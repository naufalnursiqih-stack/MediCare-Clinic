<?php

namespace App\Http\Middleware;

use App\Support\ApiSession;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memastikan pengguna sudah login ke backend MEIDAC.
 *
 * Pemakaian di route: `->middleware('api.auth:patient')` atau `'api.auth:cms'`.
 */
class EnsureApiAuthenticated
{
    public function __construct(private readonly ApiSession $session) {}

    public function handle(Request $request, Closure $next, string $guard = 'patient'): Response
    {
        if (! $this->session->check($guard)) {
            Inertia::flash('error', 'Silakan masuk terlebih dahulu.');

            return redirect()->guest(route($guard === 'cms' ? 'cms.login' : 'login'));
        }

        return $next($request);
    }
}
