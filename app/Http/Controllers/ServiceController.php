<?php

namespace App\Http\Controllers;

use App\Services\Meidac\MeidacApi;
use Inertia\Inertia;
use Inertia\Response;

class ServiceController extends Controller
{
    public function __construct(private readonly MeidacApi $api) {}

    /**
     * Informasi MCU + paket MCU aktif dari GET /api/v1/public/mcu-packages.
     */
    public function mcu(): Response
    {
        return Inertia::render('services/mcu', [
            'packages' => Inertia::defer(fn () => rescue(
                fn () => $this->api->cachedGet('public/mcu-packages', ['limit' => 50])->array(),
                null,
                false,
            )),
        ]);
    }

    public function general(): Response
    {
        return Inertia::render('services/general');
    }
}
