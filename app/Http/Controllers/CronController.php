<?php

namespace App\Http\Controllers;

use App\Services\Clinic\VisitConsents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tugas terjadwal yang dipanggil Vercel Cron (Vercel tidak menjalankan `schedule:run`).
 * Vercel mengirim header `Authorization: Bearer <CRON_SECRET>`.
 */
class CronController extends Controller
{
    public function expireVisits(Request $request, VisitConsents $consents): JsonResponse
    {
        $secret = (string) config('services.cron_secret');

        abort_if($secret === '' || ! hash_equals('Bearer '.$secret, (string) $request->header('Authorization')), 403);

        return response()->json(['expired' => $consents->expireOverdue()]);
    }
}
