<?php

namespace App\Support;

use App\Enums\StaffRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Redirect dengan cadangan yang aman, supaya pengguna tidak berakhir di halaman
 * yang salah area (portal vs CMS), tidak boleh dibuka role-nya, atau hanya menerima POST.
 */
class SafeRedirect
{
    public const CMS = 'cms';

    public const PATIENT = 'patient';

    /**
     * Area halaman dari request: 'cms' atau 'patient'.
     */
    public static function areaOf(Request $request): string
    {
        return $request->is('cms', 'cms/*') ? self::CMS : self::PATIENT;
    }

    /**
     * Halaman awal sebuah area (dipakai saat tidak ada halaman sebelumnya).
     */
    public static function homeUrl(string $area, ?StaffRole $role = null): string
    {
        if ($area === self::CMS) {
            return route($role?->homeRoute() ?? 'cms.dashboard');
        }

        return route('home');
    }

    /**
     * Kembali ke halaman sebelumnya; bila tidak diketahui atau beda area, ke beranda area yang sama.
     */
    public static function back(Request $request): RedirectResponse
    {
        $fallback = self::homeUrl(self::areaOf($request));
        $previous = url()->previous($fallback);

        if (! self::isSameHost($previous) || self::areaOf(Request::create($previous)) !== self::areaOf($request)) {
            return redirect()->to($fallback);
        }

        return redirect()->to($previous);
    }

    /**
     * Halaman yang dituju sebelum login, hanya bila masih di area yang sama,
     * dapat dibuka lewat GET, dan (untuk CMS) boleh dibuka role petugas tersebut.
     */
    public static function intended(string $area, string $fallback, ?StaffRole $role = null): RedirectResponse
    {
        $intended = session()->pull('url.intended');

        if (is_string($intended) && self::isAllowed($intended, $area, $role)) {
            return redirect()->to($intended);
        }

        return redirect()->to($fallback);
    }

    private static function isAllowed(string $url, string $area, ?StaffRole $role): bool
    {
        if (! self::isSameHost($url)) {
            return false;
        }

        $request = Request::create($url);

        if (self::areaOf($request) !== $area) {
            return false;
        }

        try {
            $route = Route::getRoutes()->match($request);
        } catch (HttpException) {
            return false;
        }

        if ($area !== self::CMS) {
            return true;
        }

        $areas = collect($route->gatherMiddleware())
            ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'staff.role:'))
            ->flatMap(fn (string $middleware) => explode(',', substr($middleware, strlen('staff.role:'))));

        return $areas->isEmpty()
            || ($role !== null && $areas->contains(fn (string $required) => $role->canAccess(StaffRole::from($required))));
    }

    private static function isSameHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return $host === null || $host === request()->getHost();
    }
}
