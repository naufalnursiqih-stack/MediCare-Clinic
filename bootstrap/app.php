<?php

use App\Http\Middleware\EnsureApiAuthenticated;
use App\Http\Middleware\EnsureStaffRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\Meidac\MeidacApiException;
use App\Support\ApiSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Di Vercel aplikasi berada di belakang proxy HTTPS; tanpa ini URL aset dibuat "http://".
        $middleware->trustProxies(at: '*');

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
            $guard = $request->is('cms', 'cms/*') ? 'cms' : 'patient';
            $session = app(ApiSession::class);

            if ($exception->isUnauthorized() && $session->check($guard)) {
                $session->logout($guard);
                Inertia::flash('error', 'Sesi login Anda telah berakhir. Silakan masuk kembali.');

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
            return back()->withErrors($exception->fieldErrors([
                'companyId' => 'companySelection',
                'companyName' => 'companyNameOther',
            ]));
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
