<?php

namespace App\Http\Middleware;

use App\Support\NavigationBadges;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menghapus titik merah menu CMS saat petugas membuka halaman menu tersebut.
 */
class MarkNavigationSeen
{
    public function __construct(private readonly NavigationBadges $badges) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Hanya kunjungan halaman penuh; polling (partial reload) tidak dihitung sebagai "dibuka".
        if ($request->isMethod('GET') && ! $request->header('X-Inertia-Partial-Data') && $response->isSuccessful()) {
            $this->badges->markSeen($request->getPathInfo());
        }

        return $response;
    }
}
