<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\McuType;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Http\Controllers\Cms\CmsController;
use App\Http\Resources\VisitResource;
use App\Models\PatientVisit;
use App\Services\Mcu\McuPackageCatalog;
use App\Services\Mcu\VisitRegistrar;
use App\Services\Meidac\MeidacApi;
use App\Support\PatientSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pendaftaran pasien (sub-role "Registrasi Peserta MCU" & "Penentuan Paket MCU").
 *
 * Satu layar: cari pasien di master pasien backend → isi data kunjungan →
 * paket & stasiun disiapkan otomatis → cetak slip antrean.
 */
class RegistrationController extends CmsController
{
    public function __construct(
        MeidacApi $api,
        private readonly McuPackageCatalog $packages,
        private readonly VisitRegistrar $registrar,
    ) {
        parent::__construct($api);
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $portalVisit = $request->query('visit') ? PatientVisit::find($request->query('visit')) : null;
        $patientId = $portalVisit?->patient_id ?? $request->integer('patient') ?: null;
        $patient = $patientId ? $this->api->get("cms/patients/{$patientId}")->array() : null;
        $snapshot = $patient ? PatientSnapshot::fromApi($patient) : null;

        return Inertia::render('cms/front-office/registration', [
            'search' => $search,
            'searchResults' => mb_strlen($search) >= 3
                ? $this->api->get('cms/patients', ['search' => $search, 'limit' => 8])->array()
                : [],
            'portalVisits' => VisitResource::collection(
                PatientVisit::query()
                    ->whereDate('visit_date', today())
                    ->where('status', VisitStatus::WaitingRegistration)
                    ->orderBy('queue_sequence')
                    ->get(),
            ),
            'portalVisit' => $portalVisit ? VisitResource::make($portalVisit) : null,
            'patient' => $patient,
            'packageOptions' => $snapshot ? $this->packages->optionsFor($snapshot['company_id'], $snapshot['gender']) : null,
            'mcuTypes' => collect(McuType::cases())->map(fn (McuType $type) => ['value' => $type->value, 'label' => $type->label()]),
            'controlPolis' => ['Poli THT', 'Poli Jantung', 'Poli Penyakit Dalam', 'Poli Gigi', 'Poli Mata', 'Poli Umum'],
        ]);
    }

    /**
     * Daftarkan kunjungan baru untuk pasien yang dipilih dari master pasien.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $patient = $this->api->get('cms/patients/'.$request->integer('patient_id'))->array();

        $visit = $this->registrar->register(PatientSnapshot::fromApi($patient), $data, PatientVisit::SOURCE_FRONT_OFFICE);

        Inertia::flash('success', "Pendaftaran berhasil · antrean {$visit->queue_number}");

        return to_route('cms.visits.slip', $visit);
    }

    /**
     * Verifikasi pasien yang sudah mendaftar & mengisi persetujuan dari portal.
     */
    public function verify(Request $request, PatientVisit $visit): RedirectResponse
    {
        $data = $this->validated($request);

        if ($visit->patient_id) {
            $visit->fill(PatientSnapshot::fromApi($this->api->get("cms/patients/{$visit->patient_id}")->array()));
        }

        $this->registrar->verifyPortalVisit($visit, $data);

        Inertia::flash('success', "Kunjungan portal terverifikasi · antrean {$visit->queue_number}");

        return to_route('cms.visits.slip', $visit);
    }

    /**
     * @return array{patient_id: int, purpose: string, mcu_type: string|null, mcu_package_id: int|null, destination_poli: string|null, complaint: string|null, work_area: string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'patient_id' => ['required', 'integer'],
            'purpose' => ['required', Rule::enum(VisitPurpose::class)],
            'mcu_type' => ['required_if:purpose,MCU', 'nullable', Rule::enum(McuType::class)],
            'mcu_package_id' => ['required_if:purpose,MCU', 'nullable', 'integer'],
            'destination_poli' => ['required_if:purpose,CONTROL', 'nullable', 'string', 'max:100'],
            'complaint' => ['required_if:purpose,GENERAL', 'nullable', 'string', 'max:1000'],
            'work_area' => ['required', Rule::in(['SURFACE', 'UNDERGROUND'])],
        ], [
            'mcu_package_id.required_if' => 'Pilih paket MCU.',
            'complaint.required_if' => 'Isi keluhan utama.',
            'destination_poli.required_if' => 'Pilih poli tujuan kontrol.',
        ]);
    }
}
