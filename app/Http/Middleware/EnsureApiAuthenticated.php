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

            $login = route($guard === 'cms' ? 'cms.login' : 'login');

            // Hanya halaman GET yang diingat; form POST/PATCH tidak bisa dibuka ulang setelah login.
            return $request->isMethod('GET') ? redirect()->guest($login) : redirect()->to($login);
        }

        return $next($request);
    }
}
