<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\McuStation;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\PatientVisit;
use App\Services\Mcu\McuQueue;
use App\Support\ApiSession;
use App\Support\StaffAccess;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Monitoring stasiun (semua role): status penyelesaian peserta — Pemeriksaan Fisik (dokter Poli MCU, beserta
 * nama dokternya), lalu tiap unit penunjang (Visus, Lab, Rontgen, Spiro, Audio, EKG, Treadmill).
 *
 * Halaman ini hanya untuk memantau, bisa dibuka semua role, dan diperbarui otomatis. Hasil stasiun diisi di dasbor unit.
 */
class MonitoringController extends Controller
{
    public function index(McuQueue $queue, ApiSession $session): Response
    {
        $role = app(StaffAccess::class)->role();

        $visits = $queue->today();
        $usedStations = collect(McuStation::cases())
            ->reject(fn (McuStation $station) => $station === McuStation::Physical)
            ->filter(fn (McuStation $station) => $visits->contains(fn (PatientVisit $visit) => $visit->stations->contains('station', $station)))
            ->values();

        return Inertia::render('cms/poli-mcu/monitoring', [
            'visits' => VisitResource::collection($visits),
            'stations' => $usedStations->map(fn (McuStation $station) => $station->toArray()),
            'readyCount' => $queue->readyForResume($visits)->count(),
            'canRecord' => $role?->canAccess(StaffRole::PoliMcu) ?? false,
        ]);
    }
}
