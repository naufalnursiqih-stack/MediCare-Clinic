<?php

namespace Tests\Feature;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Alur Pelayanan Umum: portal (antrean U-) → persetujuan umum → verifikasi Front Office
 * (tanpa paket MCU, dengan tarif konsultasi) → pemeriksaan dokter Poli Umum.
 */
class GeneralServiceTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://meidac-api.test/api/v1';

    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.meidac.url' => 'https://meidac-api.test',
            'clinic.general_consultation_fee' => 75000,
        ]);

        Http::fake([
            self::API.'/patients/me' => Http::response($this->envelope($this->patient())),
            self::API.'/cms/patients/7' => Http::response($this->envelope($this->patient())),
            self::API.'/cms/patients*' => Http::response([...$this->envelope([$this->patient()]), 'meta' => ['page' => 1, 'limit' => 8, 'total' => 1, 'totalPages' => 1]]),
            self::API.'/companies/*' => Http::response($this->envelope([])),
            self::API.'/mcu-packages*' => Http::response($this->envelope([])),
        ]);
    }

    public function test_patient_chooses_general_service_and_gets_a_general_queue_number_after_consent(): void
    {
        $this->withPatientSession()->post('/tujuan', ['purpose' => 'GENERAL', 'skip_photo' => true]);

        $visit = PatientVisit::sole();
        $this->assertSame(VisitPurpose::General, $visit->purpose);

        $this->withPatientSession()
            ->get('/consent?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page
                ->component('consent/index')
                ->where('purpose', 'GENERAL')
                ->where('documents', fn ($documents) => collect($documents)->pluck('key')->all() === ['umum', 'pelepasan']));

        // Dokumen MCU (HIV, narkoba) tidak berlaku untuk Pelayanan Umum.
        $this->withPatientSession()
            ->post('/consent', ['visitId' => $visit->id, 'agreements' => ['mcu' => true, 'umum' => true, 'pelepasan' => true], 'signature' => self::SIGNATURE])
            ->assertSessionHasErrors('agreements');

        $this->withPatientSession()
            ->post('/consent', ['visitId' => $visit->id, 'agreements' => ['umum' => true, 'pelepasan' => true], 'signature' => self::SIGNATURE])
            ->assertRedirect('/antrian?visitId='.$visit->id);

        $visit->refresh();
        // Pasien perorangan langsung mendapat nomor antrean setelah persetujuan (QR kedatangan hanya untuk rombongan).
        $this->assertSame('U-001', $visit->queue_number);
        $this->assertSame(VisitStatus::WaitingRegistration, $visit->status);
        $this->assertEqualsCanonicalizing(['umum', 'pelepasan'], $visit->consents->pluck('document')->all());
    }

    public function test_general_and_mcu_queue_numbers_are_counted_separately(): void
    {
        PatientVisit::factory()->create(['purpose' => VisitPurpose::Mcu, 'queue_sequence' => 4, 'queue_number' => 'M-004']);

        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $this->generalRegistration());

        $this->assertSame('U-001', PatientVisit::query()->where('purpose', VisitPurpose::General)->sole()->queue_number);
    }

    public function test_patient_cannot_choose_an_unavailable_purpose(): void
    {
        $this->withPatientSession()
            ->post('/tujuan', ['purpose' => 'CONTROL', 'skip_photo' => true])
            ->assertSessionHasErrors('purpose');

        $this->assertDatabaseCount('patient_visits', 0);
    }

    public function test_front_office_registers_general_walk_in_without_mcu_package(): void
    {
        $response = $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $this->generalRegistration());

        $visit = PatientVisit::sole();
        $response->assertRedirect("/cms/front-office/kunjungan/{$visit->id}/consent");

        $this->assertSame(VisitPurpose::General, $visit->purpose);
        $this->assertSame('U-001', $visit->queue_number);
        $this->assertSame('Poli Umum', $visit->destination_poli);
        $this->assertSame('Demam dan batuk sejak 3 hari', $visit->complaint);
        $this->assertSame('75000.00', $visit->consultation_fee);
        $this->assertNull($visit->mcu_package_id);
        $this->assertSame(75000.0, $visit->totalPrice());
        $this->assertCount(0, $visit->stations);
        $this->assertSame(145, $visit->examination->systolic);

        $this->asStaff('REGISTRATION')
            ->get("/cms/kunjungan/{$visit->id}/slip")
            ->assertInertia(fn (Assert $page) => $page->where('visit.consultationFee', 75000)->where('visit.totalPrice', 75000));
    }

    public function test_general_registration_requires_complaint_but_not_mcu_package(): void
    {
        $this->asStaff('REGISTRATION')
            ->post('/cms/front-office/pendaftaran', [...$this->generalRegistration(), 'complaint' => ''])
            ->assertSessionHasErrors('complaint')
            ->assertSessionDoesntHaveErrors(['mcu_package_id', 'mcu_type', 'work_area']);
    }

    public function test_front_office_verifies_portal_general_visit_keeping_its_purpose(): void
    {
        $visit = $this->portalGeneralVisit();

        // Isian MCU dari form diabaikan: jenis kunjungan mengikuti pilihan pasien di portal.
        $this->asStaff('REGISTRATION')
            ->post("/cms/front-office/pendaftaran/{$visit->id}/verifikasi", [...$this->generalRegistration(), 'purpose' => 'MCU'])
            ->assertRedirect("/cms/kunjungan/{$visit->id}/slip");

        $visit->refresh();
        $this->assertSame(VisitStatus::Waiting, $visit->status);
        $this->assertSame(VisitPurpose::General, $visit->purpose);
        $this->assertSame('U-001', $visit->queue_number);
        $this->assertSame('75000.00', $visit->consultation_fee);
    }

    public function test_front_office_queue_filters_by_visit_purpose(): void
    {
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $this->generalRegistration());
        PatientVisit::factory()->create(['purpose' => VisitPurpose::Mcu, 'status' => VisitStatus::Waiting, 'queue_sequence' => 1, 'queue_number' => 'M-001']);

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/antrian?purpose=GENERAL')
            ->assertInertia(fn (Assert $page) => $page
                ->where('purpose', 'GENERAL')
                ->where('purposeCounts', ['ALL' => 2, 'MCU' => 1, 'GENERAL' => 1])
                ->has('visits', 1)
                ->where('visits.0.queueNumber', 'U-001'));

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/antrian')
            ->assertInertia(fn (Assert $page) => $page->where('purpose', null)->has('visits', 2));
    }

    public function test_doctor_examines_general_patient_and_finishes_the_visit(): void
    {
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $this->generalRegistration());
        $visit = PatientVisit::sole();

        $this->asStaff('DOCTOR')
            ->get('/cms/poli-umum')
            ->assertInertia(fn (Assert $page) => $page->component('cms/poli-umum/home')->has('waiting', 1)->has('done', 0));

        $this->asStaff('DOCTOR')
            ->get("/cms/poli-umum/pemeriksaan/{$visit->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/poli-umum/consultation')
                ->where('consultation.complaint', 'Demam dan batuk sejak 3 hari')
                ->where('measurements.systolic', 145));

        // Membuka halaman tidak mengubah status; dokter menekan "Mulai periksa".
        $this->assertSame(VisitStatus::Waiting, $visit->fresh()->status);
        $this->asStaff('DOCTOR')->post("/cms/poli-umum/pemeriksaan/{$visit->id}/mulai")->assertRedirect("/cms/poli-umum/pemeriksaan/{$visit->id}");
        $this->assertSame(VisitStatus::InProgress, $visit->fresh()->status);

        $this->asStaff('DOCTOR')
            ->put("/cms/poli-umum/pemeriksaan/{$visit->id}", [
                'complaint' => 'Demam dan batuk sejak 3 hari',
                'physical_exam' => 'Faring hiperemis',
                'diagnosis' => 'ISPA (J06.9)',
                'prescription' => 'Paracetamol 500 mg 3x1',
            ])
            ->assertRedirect('/cms/poli-umum');

        $visit->refresh();
        $this->assertSame(VisitStatus::Done, $visit->status);
        $this->assertNotNull($visit->finished_at);
        $this->assertSame('ISPA (J06.9)', $visit->consultation->diagnosis);
        $this->assertSame('Petugas Uji', $visit->consultation->examined_by);
    }

    public function test_consultation_requires_diagnosis(): void
    {
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $this->generalRegistration());

        $this->asStaff('DOCTOR')
            ->put('/cms/poli-umum/pemeriksaan/'.PatientVisit::sole()->id, ['complaint' => 'Demam'])
            ->assertSessionHasErrors('diagnosis');
    }

    public function test_poli_umum_only_opens_verified_general_visits_for_doctors(): void
    {
        $mcuVisit = PatientVisit::factory()->create(['purpose' => VisitPurpose::Mcu, 'status' => VisitStatus::Waiting]);
        $unverified = $this->portalGeneralVisit();

        $this->asStaff('DOCTOR')->get("/cms/poli-umum/pemeriksaan/{$mcuVisit->id}")->assertNotFound();
        $this->asStaff('DOCTOR')->get("/cms/poli-umum/pemeriksaan/{$unverified->id}")->assertNotFound();
        $this->asStaff('REGISTRATION')->get('/cms/poli-umum')->assertForbidden();
    }

    private function portalGeneralVisit(): PatientVisit
    {
        return PatientVisit::factory()->forPatient(7)->create([
            'purpose' => VisitPurpose::General,
            'status' => VisitStatus::WaitingRegistration,
            'queue_sequence' => 1,
            'queue_number' => 'U-001',
            'consented_at' => now(),
        ]);
    }

    private function asStaff(string $role): self
    {
        return $this->withSession(['meidac.cms' => ['token' => 'cms-token', 'user' => ['id' => 2, 'name' => 'Petugas Uji', 'role' => $role]]]);
    }

    private function withPatientSession(): self
    {
        return $this->withSession(['meidac.patient' => ['token' => 'patient-token', 'user' => ['id' => 7, 'fullName' => 'Andi Pratama']]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function generalRegistration(): array
    {
        return [
            'purpose' => 'GENERAL',
            'complaint' => 'Demam dan batuk sejak 3 hari',
            'patient_id' => 7,
            'fullName' => 'Andi Pratama',
            'nik' => '7324011505900003',
            'phone' => '081234567890',
            'address' => 'Jl. Melati 15',
            'position' => 'Operator Dump Truck',
            'height_cm' => 170,
            'weight_kg' => 70,
            'systolic' => 145,
            'diastolic' => 92,
            'pulse' => 80,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function patient(): array
    {
        return [
            'id' => 7,
            'fullName' => 'Andi Pratama',
            'nik' => '7324011505900003',
            'gender' => 'L',
            'birthDate' => '1990-05-15',
            'medicalRecordNumber' => 'RM-202611-0001',
            'phone' => '081234567890',
            'address' => 'Jl. Melati 15',
            'currentEmployment' => ['companyId' => 1, 'companyName' => 'PT.A', 'position' => 'Operator Dump Truck'],
        ];
    }

    /**
     * @return array{success: bool, message: string, data: mixed}
     */
    private function envelope(mixed $data): array
    {
        return ['success' => true, 'message' => 'OK', 'data' => $data];
    }
}
