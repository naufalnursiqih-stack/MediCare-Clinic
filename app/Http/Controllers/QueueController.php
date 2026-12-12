<?php

namespace App\Http\Controllers;

use App\Enums\StationStatus;
use App\Enums\VisitStatus;
use App\Http\Controllers\Concerns\FindsPatientVisit;
use App\Models\PatientVisit;
use App\Models\VisitStation;
use App\Services\Mcu\PatientJourney;
use App\Services\Meidac\CurrentPatient;
use App\Support\ArrivalCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QueueController extends Controller
{
    use FindsPatientVisit;

    public function __construct(private readonly CurrentPatient $patient, private readonly PatientJourney $journey) {}

    /**
     * Halaman informasi antrean setelah persetujuan selesai, berisi tahapan langkah pasien
     * (halaman memuat ulang data ini secara berkala).
     */
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $visit = $this->findVisit($request->query('visitId'), $this->patient);

        if ($visit->needsConsent()) {
            return to_route('consent.index', ['visitId' => $visit->id]);
        }

        return Inertia::render('queue', [
            'visitId' => $visit->id,
            'purpose' => $visit->purpose,
            'queueNumber' => $visit->queue_number,
            'status' => $visit->status->value,
            'visitDate' => $visit->visit_date->toDateString(),
            'steps' => $this->journey->stepsFor($visit),
            // Semua stasiun MCU sudah dijalani: halaman antrean diganti tampilan selesai.
            'finished' => $this->journey->isFinished($visit),
            // Kedatangan: tombol "Saya sudah tiba" muncul setelah QR di meja klinik dipindai.
            'arrival' => [
                'arrivedAt' => $visit->arrived_at?->toIso8601String(),
                'needed' => $visit->status === VisitStatus::WaitingRegistration && $visit->arrived_at === null && $visit->visit_date->isToday(),
                'scanned' => $request->session()->get(ArrivalCode::SESSION_KEY) === today()->toDateString(),
            ],
            // Panggilan unit yang sedang aktif (muncul sebagai banner + getar di HP pasien).
            'call' => $this->activeCall($visit),
        ]);
    }

    /**
     * @return array{stationId: int, unit: string, calledAt: string}|null
     */
    private function activeCall(PatientVisit $visit): ?array
    {
        $reserve = (int) config('clinic.call_reserve_minutes');

        if ($visit->intake_pending && $visit->vitals_called_at?->gte(now()->subMinutes($reserve))) {
            return ['stationId' => 0, 'unit' => 'meja Tanda Vital (Front Office)', 'calledAt' => $visit->vitals_called_at->toIso8601String()];
        }

        $called = $visit->stations()
            ->where('status', StationStatus::Called)
            ->where('called_at', '>=', now()->subMinutes((int) config('clinic.call_reserve_minutes')))
            ->latest('called_at')
            ->first();

        return $called instanceof VisitStation ? [
            'stationId' => $called->id,
            'unit' => $called->station->label(),
            'calledAt' => $called->called_at->toIso8601String(),
        ] : null;
    }
}
