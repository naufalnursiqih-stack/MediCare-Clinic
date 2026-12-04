<?php

namespace App\Http\Controllers;

use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Services\Meidac\CurrentPatient;
use App\Services\Meidac\MeidacApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientProfileController extends Controller
{
    private const OTHER_COMPANY = 'Lainnya';

    public function __construct(
        private readonly MeidacApi $api,
        private readonly CurrentPatient $patient,
    ) {}

    /**
     * Profil pasien (GET /api/v1/patients/me) + riwayat kunjungan lokal.
     */
    public function show(): Response
    {
        // Halaman profil selalu mengambil data terbaru dari backend.
        $profile = $this->patient->profile(fresh: true);

        $visits = PatientVisit::query()
            ->where('patient_id', $this->patient->id())
            ->latest()
            ->limit(10)
            ->get(['id', 'purpose', 'status', 'visit_date', 'queue_number', 'created_at']);

        return Inertia::render('patient/profile', [
            'profile' => $profile,
            'visits' => $visits,
            'photo' => PatientPhoto::urlFor($this->patient->id()),
            'companies' => Inertia::defer(fn () => rescue(fn () => $this->api->cachedGet('public/companies')->array(), [], false)),
        ]);
    }

    /**
     * PATCH /api/v1/patients/me
     */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fullName' => ['required', 'string', 'min:3'],
            'phone' => ['required', 'string'],
            'address' => ['required', 'string', 'min:5'],
            'companySelection' => ['required', 'string'],
            'companyNameOther' => ['required_if:companySelection,'.self::OTHER_COMPANY, 'nullable', 'string'],
            'position' => ['required', 'string'],
        ]);

        $isOtherCompany = $data['companySelection'] === self::OTHER_COMPANY;

        $response = $this->api->as('patient')->patch('patients/me', [
            'fullName' => $data['fullName'],
            'phone' => $data['phone'],
            'address' => $data['address'],
            'position' => $data['position'],
            'companyId' => $isOtherCompany ? null : (int) $data['companySelection'],
            'companyName' => $isOtherCompany ? $data['companyNameOther'] : null,
        ]);

        if ($response->array() !== []) {
            $this->patient->remember($response->array());
        }

        Inertia::flash('success', $response->message ?: 'Profil berhasil diperbarui.');

        return to_route('patient.profile');
    }

    /**
     * Foto wajah dari kamera, disimpan di aplikasi ini (backend MEIDAC belum punya endpoint foto).
     */
    public function updatePhoto(Request $request): RedirectResponse
    {
        $data = $request->validate(['photo' => PatientPhoto::rules()], ['photo.max' => 'Ukuran foto terlalu besar.']);

        PatientPhoto::store($this->patient->id(), $data['photo'], null);
        Inertia::flash('success', 'Foto berhasil disimpan.');

        return to_route('patient.profile');
    }
}
