<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\PatientVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Antrean & routing (sub-role "Nomor Antrian & Routing"): posisi peserta di tiap stasiun,
 * status antropometri, dan cetak ulang slip. Bisa disaring per jenis kunjungan (MCU / Umum).
 */
class QueueController extends Controller
{
    public function index(Request $request): Response
    {
        // Tanggal tidak valid kembali ke hari ini (bukan error server).
        $date = rescue(fn () => Carbon::createFromFormat('!Y-m-d', (string) $request->query('date', today()->toDateString())), today(), false) ?: today();
        $purpose = VisitPurpose::tryFrom((string) $request->query('purpose'));

        $allVisits = PatientVisit::query()
            ->with(['stations', 'fitToWork', 'examination', 'consultation'])
            ->whereDate('visit_date', $date)
            ->whereIn('status', VisitStatus::queued())
            ->orderBy('purpose')
            ->orderBy('queue_sequence')
            ->get();
        $visits = $purpose ? $allVisits->where('purpose', $purpose)->values() : $allVisits;

        $stationLoad = collect(McuStation::cases())
            ->map(function (McuStation $station) use ($visits) {
                $rows = $visits->flatMap->stations->where('station', $station);

                return [
                    ...$station->toArray(),
                    'waiting' => $rows->where('status', StationStatus::Waiting)->count(),
                    'inProgress' => $rows->where('status', StationStatus::InProgress)->count(),
                    'done' => $rows->where('status', StationStatus::Done)->count(),
                ];
            })
            ->filter(fn (array $load) => $load['waiting'] + $load['inProgress'] + $load['done'] > 0)
            ->values();

        return Inertia::render('cms/front-office/queue', [
            'date' => $date->toDateString(),
            'purpose' => $purpose?->value,
            'purposeCounts' => [
                'ALL' => $allVisits->count(),
                VisitPurpose::Mcu->value => $allVisits->where('purpose', VisitPurpose::Mcu)->count(),
                VisitPurpose::General->value => $allVisits->where('purpose', VisitPurpose::General)->count(),
            ],
            'visits' => VisitResource::collection($visits),
            'stationLoad' => $stationLoad,
        ]);
    }

    /**
     * Slip antrean (bisa dicetak): nomor, identitas, checklist stasiun (MCU) atau tujuan poli & tarif (Pelayanan Umum).
     */
    public function slip(PatientVisit $visit): Response
    {
        $visit->load('stations');

        return Inertia::render('cms/front-office/slip', [
            'visit' => VisitResource::make($visit),
        ]);
    }
}
