<?php

namespace App\Http\Controllers;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use App\Services\Meidac\CurrentPatient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VisitController extends Controller
{
    public function __construct(private readonly CurrentPatient $patient) {}

    /**
     * Halaman pemilihan tujuan kunjungan (MCU / Pelayanan Umum).
     */
    public function create(): Response
    {
        return Inertia::render('visit/purpose');
    }

    /**
     * Membuat kunjungan untuk pasien yang login, lalu lanjut ke halaman persetujuan.
     *
     * Backend MEIDAC Fase 1 belum punya endpoint kunjungan, sehingga kunjungan
     * disimpan di database aplikasi ini (tabel `patient_visits`).
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'purpose' => ['required', Rule::in(VisitPurpose::portalValues())],
        ]);

        $visit = PatientVisit::create([
            ...$this->patient->visitSnapshot(),
            'source' => PatientVisit::SOURCE_PORTAL,
            'purpose' => $data['purpose'],
            'status' => VisitStatus::WaitingConsent,
            'visit_date' => today(),
        ]);

        return to_route('consent.index', ['visitId' => $visit->id]);
    }
}
