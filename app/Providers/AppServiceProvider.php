<?php

namespace App\Providers;

use App\Services\Meidac\CurrentPatient;
use App\Services\Meidac\MeidacApi;
use App\Support\ApiSession;
use App\Support\StaffAccess;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ApiSession::class);
        $this->app->scoped(CurrentPatient::class);
        $this->app->scoped(StaffAccess::class);

        $this->app->bind(MeidacApi::class, fn ($app) => new MeidacApi(
            session: $app->make(ApiSession::class),
            baseUrl: (string) config('services.meidac.url'),
            timeout: (int) config('services.meidac.timeout'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Resource dikirim sebagai props Inertia apa adanya, tanpa dibungkus key "data".
        JsonResource::withoutWrapping();

        // Alamat dengan ID yang salah format (mis. /cms/patients/abc) langsung 404, bukan error server.
        Route::pattern('visit', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');

        foreach (['patient', 'company', 'package', 'examination', 'invoice', 'batch', 'participant', 'station', 'schedule', 'attachment'] as $parameter) {
            Route::pattern($parameter, '[0-9]+');
        }
    }
}
