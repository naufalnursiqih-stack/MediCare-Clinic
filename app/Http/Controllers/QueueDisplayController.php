<?php

namespace App\Http\Controllers;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Models\PatientVisit;
use App\Models\VisitStation;
use App\Services\Clinic\DynamicQueue;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Layar TV antrean di ruang tunggu (gaya papan bandara): panggilan aktif dan pasien berikutnya per unit.
 * Hanya nomor antrean yang ditampilkan, tanpa nama pasien. Bila QUEUE_DISPLAY_KEY diisi,
 * layar dibuka dengan /layar-antrean?kunci=...
 */
class QueueDisplayController extends Controller
{
    public function __invoke(Request $request, DynamicQueue $queue): Response
    {
        $key = (string) config('clinic.display_key');
        abort_if($key !== '' && ! hash_equals($key, (string) $request->query('kunci')), 403, 'Kunci layar antrean tidak sesuai.');

        $queue->releaseExpiredCalls();
        $stations = $queue->todayStations();

        $calls = $stations
            ->filter(fn (VisitStation $station) => $station->status === StationStatus::Called)
            ->sortByDesc('called_at')
            ->map(fn (VisitStation $station) => [
                'id' => $station->id,
                'queueNumber' => $station->visit->queue_number,
                'unit' => $station->station->label(),
                'calledAt' => $station->called_at?->toIso8601String(),
            ])
            ->values();

        // Panggilan ke meja tanda vital (pasien yang didaftarkan tanpa tanda vital).
        $vitalCalls = PatientVisit::query()
            ->whereDate('visit_date', today())
            ->where('intake_pending', true)
            ->where('vitals_called_at', '>=', now()->subMinutes((int) config('clinic.call_reserve_minutes')))
            ->get()
            ->map(fn (PatientVisit $visit) => [
                'id' => 'vital-'.$visit->id,
                'queueNumber' => $visit->queue_number,
                'unit' => 'Tanda Vital',
                'calledAt' => $visit->vitals_called_at->toIso8601String(),
            ]);
        $calls = $calls->concat($vitalCalls)->sortByDesc('calledAt')->values();

        $units = collect(McuStation::cases())
            ->reject(fn (McuStation $type) => $type === McuStation::Physical)
            ->map(function (McuStation $type) use ($queue, $stations) {
                $waiting = $queue->waitingFor($type, $stations);
                $ready = $waiting->filter(fn (VisitStation $station) => $queue->blockReason($station, $stations) === null)->values();

                return [
                    'code' => $type->value,
                    'unit' => $type->label(),
                    'serving' => $stations
                        ->filter(fn (VisitStation $station) => $station->station === $type && $station->status === StationStatus::InProgress)
                        ->map(fn (VisitStation $station) => $station->visit->queue_number)
                        ->values(),
                    'next' => $ready->take(3)->map(fn (VisitStation $station) => $station->visit->queue_number)->values(),
                    'waiting' => $waiting->count(),
                    'estimatedMinutes' => $queue->estimatedWaitMinutes($type, $waiting->count()),
                ];
            })
            ->filter(fn (array $unit) => $unit['waiting'] > 0 || $unit['serving']->isNotEmpty())
            ->values();

        // Pemeriksaan dokter (Poli MCU) ditampilkan sebagai satu unit tersendiri.
        $doctor = $stations->filter(fn (VisitStation $station) => $station->station === McuStation::Physical);

        return Inertia::render('queue-display', [
            'calls' => $calls,
            'units' => $units,
            'doctor' => [
                'serving' => $doctor->where('status', StationStatus::InProgress)->map(fn (VisitStation $station) => $station->visit->queue_number)->values(),
                'next' => $queue->waitingFor(McuStation::Physical, $stations)
                    ->filter(fn (VisitStation $station) => $queue->blockReason($station, $stations, false) === null)
                    ->take(3)
                    ->map(fn (VisitStation $station) => $station->visit->queue_number)
                    ->values(),
            ],
            'clinicName' => config('app.name'),
        ]);
    }
}
