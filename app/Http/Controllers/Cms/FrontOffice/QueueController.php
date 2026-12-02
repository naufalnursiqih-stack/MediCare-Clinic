<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\PatientVisit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Antrean & routing (sub-role "Nomor Antrian & Routing"): posisi pasien di tiap stasiun,
 * cetak ulang slip, dan menyelesaikan kunjungan non-MCU.
 */
class QueueController extends Controller
{
    public function index(Request $request): Response
    {
        $date = Carbon::parse($request->query('date', today()->toDateString()));

        $visits = PatientVisit::query()
            ->with(['stations', 'fitToWork'])
            ->whereDate('visit_date', $date)
            ->whereIn('status', VisitStatus::queued())
            ->orderBy('purpose')
            ->orderBy('queue_sequence')
            ->get();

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
            'visits' => VisitResource::collection($visits),
            'stationLoad' => $stationLoad,
        ]);
    }

    /**
     * Slip antrean (bisa dicetak): nomor, identitas, dan checklist stasiun.
     */
    public function slip(PatientVisit $visit): Response
    {
        $visit->load('stations');

        return Inertia::render('cms/front-office/slip', [
            'visit' => VisitResource::make($visit),
        ]);
    }

    /**
     * Tandai kunjungan berobat/kontrol selesai (pemeriksaan poli dilakukan di luar CMS tahap ini).
     */
    public function finish(PatientVisit $visit): RedirectResponse
    {
        abort_if($visit->isMcu(), 422, 'Kunjungan MCU selesai otomatis setelah resume Fit to Work.');

        $visit->update(['status' => VisitStatus::Done, 'finished_at' => now()]);
        Inertia::flash('success', "Kunjungan {$visit->queue_number} ditandai selesai.");

        return back();
    }
}
