<?php

namespace App\Http\Controllers;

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
            'purpose' => ['required', Rule::in(PatientVisit::PURPOSES)],
        ]);

        $visit = PatientVisit::create([
            'patient_id' => $this->patient->id(),
            'patient_name' => $this->patient->name(),
            'purpose' => $data['purpose'],
            'status' => PatientVisit::STATUS_WAITING_CONSENT,
            'visit_date' => today(),
        ]);

        return to_route('consent.index', ['visitId' => $visit->id]);
    }
}
