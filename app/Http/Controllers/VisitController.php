<?php

namespace App\Http\Controllers;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use App\Services\Meidac\CurrentPatient;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kunjungan MCU dari portal pasien. Klinik saat ini hanya melayani MCU,
 * sehingga pasien tidak lagi memilih jenis kunjungan.
 */
class VisitController extends Controller
{
    public function __construct(private readonly CurrentPatient $patient) {}

    /**
     * Halaman mulai kunjungan. Bila hari ini sudah ada kunjungan yang belum selesai,
     * pasien langsung diarahkan ke langkah berikutnya dari kunjungan itu.
     */
    public function create(): Response|RedirectResponse
    {
        $openVisit = $this->openVisitToday();

        if ($openVisit !== null) {
            return $this->continueVisit($openVisit);
        }

        return Inertia::render('visit/start');
    }

    /**
     * Membuat kunjungan MCU untuk pasien yang login, lalu lanjut ke halaman persetujuan.
     *
     * Backend MEIDAC Fase 1 belum punya endpoint kunjungan, sehingga kunjungan
     * disimpan di database aplikasi ini (tabel `patient_visits`).
     */
    public function store(): RedirectResponse
    {
        $visit = $this->openVisitToday() ?? PatientVisit::create([
            ...$this->patient->visitSnapshot(),
            'source' => PatientVisit::SOURCE_PORTAL,
            'purpose' => VisitPurpose::Mcu,
            'status' => VisitStatus::WaitingConsent,
            'visit_date' => today(),
        ]);

        return $this->continueVisit($visit);
    }

    private function openVisitToday(): ?PatientVisit
    {
        return PatientVisit::query()
            ->where('patient_id', $this->patient->id())
            ->whereDate('visit_date', today())
            ->where('status', '!=', VisitStatus::Done)
            ->latest()
            ->first();
    }

    private function continueVisit(PatientVisit $visit): RedirectResponse
    {
        return $visit->status === VisitStatus::WaitingConsent
            ? to_route('consent.index', ['visitId' => $visit->id])
            : to_route('queue', ['visitId' => $visit->id]);
    }
}
