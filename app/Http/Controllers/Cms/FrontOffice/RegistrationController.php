<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\McuType;
use App\Enums\VisitStatus;
use App\Http\Controllers\Cms\CmsController;
use App\Http\Resources\VisitResource;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Services\Mcu\Anthropometry;
use App\Services\Mcu\McuPackageCatalog;
use App\Services\Mcu\VisitRegistrar;
use App\Services\Meidac\MeidacApi;
use App\Support\ApiSession;
use App\Support\PatientSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pendaftaran peserta MCU (sub-role "Registrasi Peserta MCU" & "Penentuan Paket MCU").
 *
 * Satu layar: cari pasien di master pasien backend → data pasien terisi otomatis →
 * antropometri & paket → stasiun disiapkan otomatis → cetak slip antrean.
 */
class RegistrationController extends CmsController
{
    /**
     * Data pasien yang boleh dikoreksi Front Office (PATCH /api/v1/cms/patients/{id}).
     */
    private const PATIENT_FIELDS = ['fullName', 'nik', 'phone', 'address', 'position'];

    public function __construct(
        MeidacApi $api,
        private readonly McuPackageCatalog $packages,
        private readonly VisitRegistrar $registrar,
        private readonly Anthropometry $anthropometry,
    ) {
        parent::__construct($api);
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $portalVisit = $request->query('visit')
            ? PatientVisit::query()->where('status', VisitStatus::WaitingRegistration)->find($request->query('visit'))
            : null;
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
            'photo' => $patientId ? PatientPhoto::urlFor($patientId) : null,
            'packageOptions' => $snapshot ? $this->packages->optionsFor($snapshot['company_id'], $snapshot['gender']) : null,
            'measurements' => $snapshot ? $this->anthropometry->formData($portalVisit, $snapshot['nik']) : null,
            'treadmill' => [
                'price' => (float) config('clinic.treadmill_price'),
                'minAge' => (int) config('clinic.treadmill_min_age'),
                'suggested' => VisitRegistrar::suggestsTreadmill($snapshot['birth_date'] ?? null),
            ],
            'mcuTypes' => collect(McuType::cases())->map(fn (McuType $type) => ['value' => $type->value, 'label' => $type->label()]),
        ]);
    }

    /**
     * Daftarkan kunjungan MCU baru untuk pasien yang dipilih dari master pasien.
     */
    public function store(Request $request, ApiSession $session): RedirectResponse
    {
        $data = $this->validated($request);
        $patient = $this->syncPatient($data);

        $visit = $this->registrar->register(PatientSnapshot::fromApi($patient), [
            ...$data,
            'measured_by' => $session->name('cms'),
        ], PatientVisit::SOURCE_FRONT_OFFICE);

        Inertia::flash('success', "Pendaftaran berhasil · antrean {$visit->queue_number}");

        return to_route('cms.visits.slip', $visit);
    }

    /**
     * Verifikasi pasien yang sudah mendaftar & mengisi persetujuan dari portal.
     */
    public function verify(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        $data = [...$this->validated($request), 'patient_id' => $visit->patient_id ?? $request->integer('patient_id')];
        $visit->fill(PatientSnapshot::fromApi($this->syncPatient($data)));

        $this->registrar->verifyPortalVisit($visit, [
            ...$data,
            'measured_by' => $session->name('cms'),
        ]);

        Inertia::flash('success', "Kunjungan portal terverifikasi · antrean {$visit->queue_number}");

        return to_route('cms.visits.slip', $visit);
    }

    /**
     * Ambil data pasien terbaru dari backend; bila Front Office mengoreksi isian, kirim perubahannya dulu.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function syncPatient(array $data): array
    {
        $patientId = (int) $data['patient_id'];
        $patient = $this->api->get("cms/patients/{$patientId}")->array();
        $current = [...$patient, 'position' => $patient['currentEmployment']['position'] ?? null];

        $changes = collect(self::PATIENT_FIELDS)
            ->filter(fn (string $field) => array_key_exists($field, $data) && (string) $data[$field] !== (string) ($current[$field] ?? ''))
            ->mapWithKeys(fn (string $field) => [$field => $data[$field]])
            ->all();

        if ($changes === []) {
            return $patient;
        }

        $updated = $this->api->patch("cms/patients/{$patientId}", $changes)->array();

        return isset($updated['id']) ? $updated : $this->api->get("cms/patients/{$patientId}")->array();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'patient_id' => ['required', 'integer'],
            'fullName' => ['required', 'string', 'min:3', 'max:255'],
            'nik' => ['required', 'digits:16'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:500'],
            'position' => ['nullable', 'string', 'max:255'],
            'mcu_type' => ['required', Rule::enum(McuType::class)],
            'mcu_package_id' => ['required', 'integer'],
            'work_area' => ['required', Rule::in(['SURFACE', 'UNDERGROUND'])],
            'include_treadmill' => ['required', 'boolean'],
            ...Anthropometry::rules(),
        ], [
            'mcu_package_id.required' => 'Pilih paket MCU.',
            'nik.digits' => 'NIK harus 16 digit angka.',
            ...Anthropometry::messages(),
        ]);

        return [
            ...$data,
            'include_treadmill' => (bool) $data['include_treadmill'],
            'measurements' => array_intersect_key($data, array_flip(Anthropometry::FIELDS)),
        ];
    }
}
