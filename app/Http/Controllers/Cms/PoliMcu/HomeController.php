<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\FitStatus;
use App\Enums\ResultFlag;
use App\Enums\VisitPurpose;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\FitToWorkResult;
use App\Models\VisitStation;
use App\Services\Clinic\PatientBoard;
use App\Services\Mcu\McuQueue;
use App\Support\ApiSession;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda Poli MCU: antrean pemeriksaan fisik, peserta siap resume,
 * temuan hari ini, dan rekap Fit to Work hari ini.
 */
class HomeController extends Controller
{
    public function __invoke(ApiSession $session, McuQueue $queue, PatientBoard $board): Response
    {
        $visits = $queue->today();

        $findings = VisitStation::query()
            ->with('visit')
            ->whereIn('flag', [ResultFlag::Attention, ResultFlag::Critical])
            ->whereHas('visit', fn ($query) => $query->whereDate('visit_date', today())->where('purpose', VisitPurpose::Mcu))
            ->latest('finished_at')
            ->limit(10)
            ->get()
            ->map(fn (VisitStation $station) => [
                'visitId' => $station->patient_visit_id,
                'patientName' => $station->visit->patient_name,
                'station' => $station->station->shortLabel(),
                'result' => $station->result,
                'flag' => $station->flag->value,
            ]);

        $todayResults = FitToWorkResult::query()
            ->whereDate('decided_at', today())
            ->get()
            ->countBy(fn (FitToWorkResult $result) => $result->decision->value);

        return Inertia::render('cms/poli-mcu/home', [
            'board' => $board->toArray(),
            'staffName' => $session->name('cms'),
            // Beranda menampilkan antrean sesuai urutan nomor; yang sedang diperiksa cukup ditandai.
            'physicalQueue' => VisitResource::collection($queue->awaitingPhysical($visits)->sortBy('queue_sequence')->values()),
            'readyForResume' => VisitResource::collection($queue->readyForResume($visits)),
            'inStations' => $queue->inSupportingStations($visits)->count(),
            'findings' => $findings,
            'fitSummary' => collect(FitStatus::cases())->map(fn (FitStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
                'count' => $todayResults->get($status->value, 0),
            ]),
        ]);
    }
}
