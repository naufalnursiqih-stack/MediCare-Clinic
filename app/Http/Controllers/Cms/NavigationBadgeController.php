<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Support\NavigationBadges;
use Illuminate\Http\JsonResponse;

/**
 * Status titik merah menu CMS, diambil berkala oleh sidebar.
 */
class NavigationBadgeController extends Controller
{
    public function __invoke(NavigationBadges $badges): JsonResponse
    {
        return response()->json(['badges' => $badges->badges()]);
    }
}
