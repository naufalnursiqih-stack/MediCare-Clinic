<?php

namespace App\Http\Controllers\Cms\PoliUmum;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\PatientVisit;
use App\Services\Clinic\PatientBoard;
use App\Support\ApiSession;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda Poli Umum: antrean pasien Pelayanan Umum hari ini yang sudah diverifikasi Front Office,
 * dan pasien yang sudah selesai diperiksa dokter.
 */
class HomeController extends Controller
{
    public function __invoke(ApiSession $session, PatientBoard $board): Response
    {
        $visits = PatientVisit::query()
            ->with(['examination', 'consultation'])
            ->queuedToday()
            ->whereIn('purpose', VisitPurpose::seenByGeneralDoctor())
            ->orderBy('queue_sequence')
            ->get();

        [$done, $waiting] = $visits->partition(fn (PatientVisit $visit) => $visit->status === VisitStatus::Done);

        return Inertia::render('cms/poli-umum/home', [
            'board' => $board->toArray(),
            'staffName' => $session->name('cms'),
            'waiting' => VisitResource::collection($waiting->values()),
            'done' => VisitResource::collection($done->sortByDesc('finished_at')->values()),
            'waitingVerification' => PatientVisit::query()
                ->whereDate('visit_date', today())
                ->whereIn('purpose', VisitPurpose::seenByGeneralDoctor())
                ->where('status', VisitStatus::WaitingRegistration)
                ->count(),
        ]);
    }
}
