<?php

namespace App\Http\Middleware;

use App\Support\ApiSession;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => fn () => [
                'patient' => app(ApiSession::class)->user('patient'),
                'cms' => app(ApiSession::class)->user('cms'),
                // Role tampilan CMS (null bila belum dipetakan) & unit penunjang akun (unitCode).
                'staffRole' => app(StaffAccess::class)->role()?->value,
                'unitAccess' => app(ApiSession::class)->check('cms') ? app(StaffAccess::class)->toArray() : null,
            ],
        ];
    }
}
