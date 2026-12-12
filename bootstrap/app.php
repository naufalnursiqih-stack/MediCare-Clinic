<?php

use App\Http\Middleware\EnsureApiAuthenticated;
use App\Http\Middleware\EnsureStaffRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\Meidac\MeidacApiException;
use App\Support\ApiSession;
use App\Support\SafeRedirect;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Di Vercel aplikasi berada di belakang proxy HTTPS; tanpa ini URL aset dibuat "http://".
        // Di server sendiri, isi TRUSTED_PROXIES dengan IP proxy/load balancer (pisahkan dengan koma).
        $proxies = (string) env('TRUSTED_PROXIES', '*');
        $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'api.auth' => EnsureApiAuthenticated::class,
            'staff.role' => EnsureStaffRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia')),
        );

        /*
         * Error dari backend MEIDAC diubah menjadi tampilan yang ramah pengguna:
         * - 401 saat sudah login  → sesi dihapus, kembali ke halaman login
         * - request GET           → halaman error
         * - request POST/PATCH/PUT → kembali ke form dengan pesan & error per field
         */
        $exceptions->render(function (MeidacApiException $exception, Request $request) {
            $guard = SafeRedirect::areaOf($request);
            $session = app(ApiSession::class);

            if ($exception->isUnauthorized() && $session->check($guard)) {
                $session->logout($guard);
                Inertia::flash('error', 'Sesi login Anda telah berakhir. Silakan masuk kembali.');

                // Setelah login ulang, petugas/pasien kembali ke halaman yang sedang dibuka.
                if ($request->isMethod('GET')) {
                    redirect()->setIntendedUrl($request->fullUrl());
                }

                return redirect()->route($guard === 'cms' ? 'cms.login' : 'login');
            }

            if ($request->isMethod('GET')) {
                $status = $exception->status ?: 503;

                return Inertia::render('error', [
                    'status' => $status,
                    'message' => $exception->getMessage(),
                    'area' => $guard,
                ])->toResponse($request)->setStatusCode($status >= 400 ? $status : 502);
            }

            Inertia::flash('error', $exception->getMessage());

            // Form portal & CMS memakai 'companySelection' untuk dropdown perusahaan.
            return SafeRedirect::back($request)->withErrors($exception->fieldErrors([
                'companyId' => 'companySelection',
                'companyName' => 'companyNameOther',
            ]));
        });

        // Validasi gagal tanpa halaman sebelumnya: tetap di area yang sama (CMS tidak terlempar ke beranda portal).
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($exception->redirectTo === null && ! $request->expectsJson()) {
                $exception->redirectTo(SafeRedirect::back($request)->getTargetUrl());
            }

            return null;
        });

        // Token CSRF kedaluwarsa (419), mis. halaman dibiarkan terbuka lama: kembali ke halaman tadi, bukan layar error.
        $exceptions->respond(function (SymfonyResponse $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() !== 419 || $request->is('api/*')) {
                return $response;
            }

            Inertia::flash('error', 'Halaman sudah terlalu lama dibuka. Silakan ulangi lagi.');

            return SafeRedirect::back($request);
        });

        // 403 / 404 dari aplikasi ini (mis. kunjungan bukan milik pasien) ditampilkan dengan halaman error Inertia.
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            $status = $exception->getStatusCode();

            if (! in_array($status, [403, 404], true) || $request->is('api/*')) {
                return null;
            }

            return Inertia::render('error', [
                'status' => $status,
                'message' => $exception->getMessage() ?: ($status === 404 ? 'Halaman tidak ditemukan.' : 'Akses ditolak.'),
                'area' => $request->is('cms', 'cms/*') ? 'cms' : 'patient',
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
