<?php

namespace App\Http\Middleware;

use App\Enums\StaffRole;
use App\Support\ApiSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi halaman CMS sesuai role tampilan petugas.
 *
 * Pemakaian: `->middleware('staff.role:front_office')` atau `'staff.role:front_office,poli_mcu'`.
 * Super User selalu boleh masuk. Hak ubah data tetap dicek ulang oleh backend MEIDAC.
 */
class EnsureStaffRole
{
    public function __construct(private readonly ApiSession $session) {}

    public function handle(Request $request, Closure $next, string ...$areas): Response
    {
        $role = StaffRole::fromBackendRole($this->session->user('cms')['role'] ?? null);

        abort_if($role === null, 403, 'Role akun Anda belum dipetakan ke menu CMS. Hubungi Super User.');

        $allowed = collect($areas)
            ->map(fn (string $area) => StaffRole::from($area))
            ->contains(fn (StaffRole $area) => $role->canAccess($area));

        abort_unless($allowed, 403, 'Halaman ini tidak tersedia untuk role '.$role->label().'.');

        return $next($request);
    }
}
