<?php

namespace App\Http\Middleware;

use App\Models\TrashedPatient;
use App\Services\Meidac\CurrentPatient;
use App\Services\Meidac\MeidacApi;
use App\Services\Meidac\MeidacApiException;
use App\Support\ApiSession;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memastikan pengguna sudah login ke backend MEIDAC.
 *
 * Pemakaian di route: `->middleware('api.auth:patient')` atau `'api.auth:cms'`.
 *
 * Akun petugas dicek ulang ke backend secara berkala (GET auth/cms/me). Akun yang dinonaktifkan
 * atau tokennya dicabut langsung keluar (respons 401 ditangani di bootstrap/app.php), dan
 * perubahan role/unit di backend ikut terbawa tanpa perlu login ulang.
 */
class EnsureApiAuthenticated
{
    /** Jeda pengecekan ulang akun petugas (detik). */
    public const RECHECK_SECONDS = 300;

    public function __construct(
        private readonly ApiSession $session,
        private readonly MeidacApi $api,
    ) {}

    public function handle(Request $request, Closure $next, string $guard = 'patient'): Response
    {
        if (! $this->session->check($guard)) {
            Inertia::flash('error', 'Silakan masuk terlebih dahulu.');

            $login = route($guard === 'cms' ? 'cms.login' : 'login');

            // Hanya halaman GET yang diingat; form POST/PATCH tidak bisa dibuka ulang setelah login.
            return $request->isMethod('GET') ? redirect()->guest($login) : redirect()->to($login);
        }

        if ($guard === 'cms') {
            $this->recheckStaffAccount();
        }

        // Pasien yang dihapus di klinik saat masih login: sesinya diakhiri.
        if ($guard === 'patient' && $this->isTrashedPatient()) {
            $this->session->logout('patient');
            Inertia::flash('error', 'Akun ini sudah dihapus dari klinik. Daftar ulang dengan email lain atau hubungi Front Office.');

            return redirect()->route('login');
        }

        return $next($request);
    }

    private function isTrashedPatient(): bool
    {
        if (! TrashedPatient::query()->exists()) {
            return false;
        }

        $id = (int) rescue(fn () => app(CurrentPatient::class)->id(), 0, false);

        return $id > 0 && TrashedPatient::isTrashed($id);
    }

    private function recheckStaffAccount(): void
    {
        $checkedAt = $this->session->checkedAt('cms');

        // Sesi lama tanpa catatan waktu cek: mulai dihitung sekarang.
        if ($checkedAt === 0) {
            $this->session->markChecked('cms');

            return;
        }

        if (now()->getTimestamp() - $checkedAt < self::RECHECK_SECONDS) {
            return;
        }

        try {
            $data = $this->api->as('cms')->get('auth/cms/me')->array();
        } catch (MeidacApiException $exception) {
            // 401 = token dicabut / akun dinonaktifkan → ditangani sebagai sesi berakhir.
            if ($exception->isUnauthorized()) {
                throw $exception;
            }

            // Backend sedang tidak bisa dihubungi: jangan blokir petugas, coba lagi nanti.
            return;
        }

        $account = is_array($data['user'] ?? null) ? $data['user'] : $data;

        if (strtoupper((string) ($account['status'] ?? 'ACTIVE')) !== 'ACTIVE') {
            throw new MeidacApiException('Akun Anda sudah dinonaktifkan.', 401, 'ACCOUNT_INACTIVE');
        }

        $this->session->updateUser('cms', [...($this->session->user('cms') ?? []), ...$account]);
        $this->session->markChecked('cms');
    }
}
