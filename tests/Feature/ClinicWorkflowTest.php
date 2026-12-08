<?php

namespace Tests\Feature;

use App\Enums\FitStatus;
use App\Enums\InvoiceStatus;
use App\Enums\McuStation;
use App\Enums\PaymentMethod;
use App\Enums\ResultFlag;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\CompanyInvoice;
use App\Models\ControlSchedule;
use App\Models\McuBatch;
use App\Models\McuPackageAddon;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Models\VisitStation;
use App\Services\Mcu\ExaminationForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Alur Front Office → Poli MCU → Billing dengan backend MEIDAC dipalsukan.
 */
class ClinicWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://meidac-api.test/api/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.meidac.url' => 'https://meidac-api.test']);

        Http::fake([
            self::API.'/cms/patients/7' => Http::response($this->envelope($this->patient())),
            // PATCH koreksi data pasien & GET ulang memakai URL yang sama.
            self::API.'/cms/patients*' => Http::response([...$this->envelope([$this->patient()]), 'meta' => ['page' => 1, 'limit' => 8, 'total' => 1, 'totalPages' => 1]]),
            self::API.'/companies/1/mcu-packages' => Http::response($this->envelope([
                ['mcuPackageId' => 1, 'customPrice' => 1100000, 'status' => 'ACTIVE', 'mcuPackage' => ['id' => 1, 'code' => 'KMU01', 'name' => 'KMU01 CAV MALE', 'price' => 1250000]],
                ['mcuPackageId' => 2, 'customPrice' => null, 'status' => 'ACTIVE', 'mcuPackage' => ['id' => 2, 'code' => 'KMU01', 'name' => 'KMU01 CAV FEMALE', 'price' => 1250000]],
            ])),
            self::API.'/mcu-packages/1' => Http::response($this->envelope([
                'id' => 1,
                'examinations' => [
                    ['name' => 'Leukosit', 'category' => ['name' => 'Hematologi Rutin', 'unit' => ['name' => 'LABORATORIUM']]],
                    ['name' => 'Thorax PA', 'category' => ['name' => 'Thoraks', 'unit' => ['name' => 'RADIOLOGI']]],
                    ['name' => 'Amphetamine', 'category' => ['name' => 'Urinalysis NAPZA', 'unit' => ['name' => 'LABORATORIUM']]],
                ],
            ])),
            self::API.'/mcu-packages*' => Http::response($this->envelope([])),
        ]);
    }

    public function test_front_office_registers_mcu_visit_with_contract_price_and_stations(): void
    {
        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?patient=7')
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/front-office/registration')
                ->where('packageOptions.contracted', true)
                ->has('packageOptions.options', 1)
                ->where('packageOptions.options.0.name', 'KMU01 CAV MALE'));

        $response = $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $this->mcuRegistration());

        $visit = PatientVisit::sole();
        $response->assertRedirect("/cms/kunjungan/{$visit->id}/slip");

        $this->assertSame('M-001', $visit->queue_number);
        $this->assertSame(VisitStatus::Waiting, $visit->status);
        $this->assertSame('1100000.00', $visit->package_price);
        $this->assertSame('PT.A', $visit->company_name);
        $this->assertSame(
            [McuStation::Physical, McuStation::Laboratory, McuStation::Radiology],
            $visit->stations->pluck('station')->all(),
        );

        // Antropometri diukur Front Office saat registrasi.
        $this->assertEquals(170, $visit->examination->height_cm);
        $this->assertSame(145, $visit->examination->systolic);
        $this->assertSame('Petugas Uji', $visit->examination->measured_by);
    }

    public function test_registration_form_is_prefilled_and_suggests_treadmill_from_age(): void
    {
        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?patient=7')
            ->assertInertia(fn (Assert $page) => $page
                ->where('patient.fullName', 'Andi Pratama')
                ->where('patient.address', 'Jl. Melati 15')
                ->where('treadmill.suggested', true)
                ->where('treadmill.price', 500000)
                ->where('measurements.height_cm', ''));
    }

    public function test_treadmill_adds_station_price_and_invoice_line(): void
    {
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', [...$this->mcuRegistration(), 'include_treadmill' => true]);

        $visit = PatientVisit::with('stations')->sole();
        $this->assertTrue($visit->includes_treadmill);
        $this->assertSame('500000.00', $visit->treadmill_price);
        $this->assertSame(1600000.0, $visit->totalPrice());
        $this->assertSame(McuStation::Treadmill, $visit->stations->last()->station);

        $visit->update(['status' => VisitStatus::Done]);

        $this->asStaff('FINANCE')
            ->get('/cms/front-office/billing?period='.now()->format('Y-m'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pending.0.total', 1600000)
                ->where('pending.0.lines.1.description', 'Tambahan Treadmill'));
    }

    public function test_package_treadmill_price_and_checked_visus_set_route_and_bill(): void
    {
        McuPackageAddon::factory()->create(['mcu_package_id' => 1, 'treadmill_price' => 450000, 'visus_enabled' => true]);

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?patient=7')
            ->assertInertia(fn (Assert $page) => $page
                ->where('packageOptions.options.0.addons', ['treadmill' => 450000])
                ->where('packageOptions.options.0.includesVisus', true));

        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', [...$this->mcuRegistration(), 'include_treadmill' => true]);

        // Visus bagian dari isi paket: stasiun ada, tanpa biaya tambahan.
        $visit = PatientVisit::with('stations')->sole();
        $this->assertSame('450000.00', $visit->treadmill_price);
        $this->assertTrue($visit->includes_visus);
        $this->assertNull($visit->visus_price);
        $this->assertSame(1550000.0, $visit->totalPrice());
        $this->assertSame(
            [McuStation::Physical, McuStation::Eye, McuStation::Laboratory, McuStation::Radiology, McuStation::Treadmill],
            $visit->stations->pluck('station')->all(),
        );

        $visit->update(['status' => VisitStatus::Done]);

        $this->asStaff('FINANCE')
            ->get('/cms/front-office/billing?period='.now()->format('Y-m'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pending.0.total', 1550000)
                ->has('pending.0.lines', 2)
                ->where('pending.0.lines.1.description', 'Tambahan Treadmill'));
    }

    public function test_package_that_contains_treadmill_is_flagged_and_not_charged_extra(): void
    {
        // Paket 1 (paket kontrak PT.A untuk peserta laki-laki) berisi pemeriksaan treadmill.
        Http::swap(new HttpFactory(app('events')));
        Http::fake([
            self::API.'/cms/patients/7' => Http::response($this->envelope($this->patient())),
            self::API.'/cms/patients*' => Http::response([...$this->envelope([$this->patient()]), 'meta' => ['page' => 1, 'limit' => 8, 'total' => 1, 'totalPages' => 1]]),
            self::API.'/companies/1/mcu-packages' => Http::response($this->envelope([
                ['mcuPackageId' => 1, 'customPrice' => 1100000, 'status' => 'ACTIVE', 'mcuPackage' => ['id' => 1, 'code' => 'KMU01', 'name' => 'KMU01 CAV MALE', 'price' => 1250000]],
                ['mcuPackageId' => 2, 'customPrice' => null, 'status' => 'ACTIVE', 'mcuPackage' => ['id' => 2, 'code' => 'KMU01', 'name' => 'KMU01 CAV FEMALE', 'price' => 1250000]],
            ])),
            self::API.'/mcu-packages/1' => Http::response($this->envelope([
                'id' => 1,
                'examinations' => [['name' => 'Treadmill Test', 'category' => ['name' => 'Treadmill', 'unit' => ['name' => 'TREADMILL']]]],
            ])),
            self::API.'/mcu-packages*' => Http::response($this->envelope([])),
        ]);

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?patient=7')
            ->assertInertia(fn (Assert $page) => $page
                ->where('packageOptions.options.0.includesTreadmill', true));

        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', [...$this->mcuRegistration(), 'include_treadmill' => true]);

        $visit = PatientVisit::sole();
        $this->assertTrue($visit->includes_treadmill);
        $this->assertNull($visit->treadmill_price);
        $this->assertSame(1100000.0, $visit->totalPrice());
    }

    public function test_patient_without_contract_only_gets_general_packages(): void
    {
        // PT.A belum punya kontrak; daftar paket aktif berisi paket khusus perusahaan lain dan paket umum.
        Http::swap(new HttpFactory(app('events')));
        Http::fake([
            self::API.'/cms/patients/7' => Http::response($this->envelope($this->patient())),
            self::API.'/cms/patients*' => Http::response([...$this->envelope([$this->patient()]), 'meta' => ['page' => 1, 'limit' => 8, 'total' => 1, 'totalPages' => 1]]),
            self::API.'/companies/1/mcu-packages' => Http::response($this->envelope([])),
            self::API.'/mcu-packages*' => Http::response($this->envelope([
                ['id' => 10, 'code' => 'LYC', 'name' => 'PT. LYCON ASIA MANDIRI (CANDIDATE)', 'price' => 900000],
                ['id' => 11, 'code' => 'UMUM', 'name' => 'UMUM', 'price' => 750000],
                ['id' => 12, 'code' => 'DASAR', 'name' => 'PAKET MCU DASAR', 'price' => 500000],
            ])),
        ]);

        // Belum ada paket umum yang ditandai: semua paket ditawarkan tanpa pilihan otomatis.
        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?patient=7')
            ->assertInertia(fn (Assert $page) => $page
                ->where('packageOptions.contracted', false)
                ->where('packageOptions.preselect', false)
                ->has('packageOptions.options', 3));

        // Paket khusus perusahaan lain tidak pernah ditawarkan.
        McuPackageAddon::factory()->create(['mcu_package_id' => 10, 'owner_company_id' => 9, 'owner_company_name' => 'PT. Lycon']);

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?patient=7')
            ->assertInertia(fn (Assert $page) => $page->has('packageOptions.options', 2));

        McuPackageAddon::factory()->create(['mcu_package_id' => 11, 'is_general' => true]);
        McuPackageAddon::factory()->create(['mcu_package_id' => 12, 'is_general' => true]);

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?patient=7')
            ->assertInertia(fn (Assert $page) => $page
                ->where('packageOptions.contracted', false)
                ->where('packageOptions.preselect', true)
                ->has('packageOptions.options', 2)
                ->where('packageOptions.options.0.name', 'UMUM')
                ->where('packageOptions.options.1.name', 'PAKET MCU DASAR'));
    }

    public function test_contracted_company_ignores_general_packages(): void
    {
        McuPackageAddon::factory()->create(['mcu_package_id' => 3, 'is_general' => true]);

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?patient=7')
            ->assertInertia(fn (Assert $page) => $page
                ->where('packageOptions.contracted', true)
                ->where('packageOptions.preselect', true)
                ->has('packageOptions.options', 1)
                ->where('packageOptions.options.0.name', 'KMU01 CAV MALE'));
    }

    public function test_package_without_treadmill_or_visus_cannot_add_them(): void
    {
        McuPackageAddon::factory()->create(['mcu_package_id' => 1, 'treadmill_enabled' => false, 'treadmill_price' => null, 'visus_enabled' => false]);

        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', [...$this->mcuRegistration(), 'include_treadmill' => true, 'include_visus' => true]);

        $visit = PatientVisit::with('stations')->sole();
        $this->assertFalse($visit->includes_treadmill);
        $this->assertNull($visit->treadmill_price);
        $this->assertFalse($visit->includes_visus);
        $this->assertNull($visit->visus_price);
        $this->assertFalse($visit->stations->contains('station', McuStation::Eye));
        $this->assertSame(1100000.0, $visit->totalPrice());
    }

    public function test_portal_visits_waiting_verification_list_newest_first(): void
    {
        $older = PatientVisit::factory()->forPatient(8)->create(['status' => VisitStatus::WaitingRegistration, 'consented_at' => now()->subMinutes(10)]);
        $newer = PatientVisit::factory()->forPatient(9)->create(['status' => VisitStatus::WaitingRegistration, 'consented_at' => now()]);

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran')
            ->assertInertia(fn (Assert $page) => $page
                ->where('portalVisits.0.id', $newer->id)
                ->where('portalVisits.1.id', $older->id));
    }

    public function test_navigation_badge_shows_new_portal_visit_until_menu_is_opened(): void
    {
        PatientVisit::factory()->forPatient(8)->create(['status' => VisitStatus::WaitingRegistration, 'consented_at' => now()]);

        $this->asStaff('REGISTRATION')->getJson('/cms/nav-badges')
            ->assertOk()
            ->assertJsonPath('badges./cms/front-office/pendaftaran', true)
            ->assertJsonPath('badges./cms/poli-umum', false);

        $this->asStaff('REGISTRATION')->get('/cms/front-office/pendaftaran')->assertOk();
        $this->asStaff('REGISTRATION')->getJson('/cms/nav-badges')->assertJsonPath('badges./cms/front-office/pendaftaran', false);

        $this->travel(1)->minutes();
        PatientVisit::factory()->forPatient(9)->create(['status' => VisitStatus::WaitingRegistration, 'consented_at' => now()]);

        $this->asStaff('REGISTRATION')->getJson('/cms/nav-badges')->assertJsonPath('badges./cms/front-office/pendaftaran', true);
    }

    public function test_registration_requires_anthropometry(): void
    {
        $this->asStaff('REGISTRATION')
            ->post('/cms/front-office/pendaftaran', [...$this->mcuRegistration(), 'height_cm' => '', 'systolic' => ''])
            ->assertSessionHasErrors(['height_cm', 'systolic']);

        $this->assertSame(0, PatientVisit::count());
    }

    public function test_front_office_correction_of_patient_data_is_sent_to_backend(): void
    {
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', [...$this->mcuRegistration(), 'phone' => '089999999999']);

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && $request->url() === self::API.'/cms/patients/7'
            && $request->data() === ['phone' => '089999999999']);
    }

    public function test_unchanged_patient_data_is_not_patched(): void
    {
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $this->mcuRegistration());

        Http::assertNotSent(fn (Request $request) => $request->method() === 'PATCH');
    }

    public function test_front_office_fills_missing_anthropometry_from_queue(): void
    {
        $visit = PatientVisit::factory()->forPatient(7)->create(['status' => VisitStatus::Waiting, 'nik' => '7324011505900003']);

        $this->asStaff('REGISTRATION')
            ->get("/cms/front-office/antrian/{$visit->id}/antropometri")
            ->assertInertia(fn (Assert $page) => $page->component('cms/front-office/anthropometry'));

        $this->asStaff('REGISTRATION')
            ->put("/cms/front-office/antrian/{$visit->id}/antropometri", $this->measurements())
            ->assertRedirect('/cms/front-office/antrian');

        $this->assertTrue($visit->examination()->sole()->hasMeasurements());
    }

    public function test_staff_saves_patient_photo(): void
    {
        $this->asStaff('REGISTRATION')
            ->from('/cms/front-office/pendaftaran?patient=7')
            ->post('/cms/patients/7/foto', ['photo' => 'data:image/jpeg;base64,/9j/4AAQ'])
            ->assertRedirect('/cms/front-office/pendaftaran?patient=7');

        $this->assertSame('Petugas Uji', PatientPhoto::sole()->taken_by);
    }

    public function test_front_office_verifies_portal_visit(): void
    {
        $visit = PatientVisit::factory()->forPatient(7)->create([
            'purpose' => VisitPurpose::Mcu,
            'status' => VisitStatus::WaitingRegistration,
            'queue_sequence' => 1,
            'queue_number' => 'M-001',
            'consented_at' => now(),
        ]);

        $this->asStaff('REGISTRATION')
            ->post("/cms/front-office/pendaftaran/{$visit->id}/verifikasi", $this->mcuRegistration())
            ->assertRedirect("/cms/kunjungan/{$visit->id}/slip");

        $visit->refresh();
        $this->assertSame(VisitStatus::Waiting, $visit->status);
        $this->assertSame('M-001', $visit->queue_number);
        $this->assertCount(3, $visit->stations);
    }

    public function test_batch_upload_skips_invalid_rows_and_check_in_creates_visit(): void
    {
        $csv = "NIK,Nama,Jabatan,Area kerja\n"
            ."7324011505900003,Andi Pratama,Operator Dump Truck,Underground\n"
            ."12345,NIK Salah,Helper,Surface\n";

        $this->asStaff('REGISTRATION')->post('/cms/front-office/rombongan', [
            'company_id' => 1,
            'company_name' => 'PT.A',
            'scheduled_date' => today()->toDateString(),
            'mcu_type' => 'ANNUAL',
            'file' => UploadedFile::fake()->createWithContent('peserta.csv', $csv),
        ])->assertRedirect();

        $batch = McuBatch::sole();
        $participant = $batch->participants()->sole();
        $this->assertSame('L', $participant->gender);
        $this->assertSame('1990-05-15', $participant->birth_date->toDateString());
        $this->assertSame('UNDERGROUND', $participant->work_area);

        $this->asStaff('REGISTRATION')
            ->post("/cms/front-office/rombongan/{$batch->id}/peserta/{$participant->id}/hadir")
            ->assertRedirect();

        $participant->refresh();
        $this->assertNotNull($participant->arrived_at);
        $this->assertSame('M-001', $participant->visit->queue_number);
        $this->assertSame(PatientVisit::SOURCE_BATCH, $participant->visit->source);
    }

    public function test_poli_mcu_examination_completes_physical_station_and_routes_to_next(): void
    {
        $visit = $this->registeredVisit();

        $this->asStaff('DOCTOR')
            ->get("/cms/poli-mcu/pemeriksaan/{$visit->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/poli-mcu/examination')
                ->where('examination.exposures', ['Debu', 'Bising', 'Getaran', 'Ergonomi', 'Shift malam'])
                ->where('measurements.systolic', 145)
                ->where('examination.physical_exam.paru__ronki.value', 'Tidak Ada')
                ->where('examination.physical_exam.refleks__kpr.value', null));

        // Monitoring menampilkan nama dokter yang sedang memeriksa.
        $this->asStaff('FINANCE')
            ->get('/cms/poli-mcu/monitoring')
            ->assertInertia(fn (Assert $page) => $page
                ->where('visits.0.stations', fn ($stations) => collect($stations)->firstWhere('code', 'FIS')['performedBy'] === 'Petugas Uji'));

        $physical = $this->answers(ExaminationForm::PHYSICAL);
        $physical['paru__ronki'] = ['value' => 'Ada', 'side' => 'Kanan', 'note' => 'basah'];
        $anamnesis = $this->answers(ExaminationForm::ANAMNESIS);
        $anamnesis['kebiasaan__merokok'] = ['value' => 'Ya', 'side' => null, 'note' => '1 bungkus/hari'];
        $anamnesis['riwayat__asma'] = ['value' => 'Ya', 'side' => null, 'note' => null];

        $this->asStaff('DOCTOR')->put("/cms/poli-mcu/pemeriksaan/{$visit->id}", [
            'exposures' => ['Debu'],
            'ppe_usage' => 'Selalu',
            'work_accident' => 'Tidak',
            'anamnesis' => $anamnesis,
            'physical_exam' => $physical,
            'odontogram' => ['18' => 'c', '99' => 'X'],
        ])->assertRedirect();

        $examination = $visit->examination()->sole();
        $this->assertSame('Ya', $examination->smoking);
        $this->assertSame(['Asma'], $examination->medical_history);
        $this->assertSame(['Paru · Ronki' => 'Ada (Kanan) – basah'], $examination->physical_findings);
        $this->assertSame([18 => 'C'], $examination->odontogram);

        $stations = $visit->stations()->get()->keyBy(fn (VisitStation $station) => $station->station->value);
        $this->assertSame(StationStatus::Done, $stations['FIS']->status);
        $this->assertSame('Petugas Uji', $stations['FIS']->recorded_by);
        $this->assertSame(ResultFlag::Attention, $stations['FIS']->flag);
        $this->assertStringContainsString('Paru · Ronki: Ada (Kanan) – basah', (string) $stations['FIS']->result);
        $this->assertStringContainsString('TD 145/92', (string) $stations['FIS']->result);
        // Stasiun berikutnya menunggu dipanggil nakes unit, tidak dimulai otomatis.
        $this->assertSame(StationStatus::Waiting, $stations['LAB']->status);
        $this->assertSame(VisitStatus::InProgress, $visit->fresh()->status);
    }

    public function test_poli_mcu_requires_mandatory_items_but_not_optional_ones(): void
    {
        $visit = $this->registeredVisit();
        $physical = $this->answers(ExaminationForm::PHYSICAL);
        $physical['paru__ronki']['value'] = null;

        $this->asStaff('DOCTOR')
            ->put("/cms/poli-mcu/pemeriksaan/{$visit->id}", [
                'ppe_usage' => 'Selalu',
                'work_accident' => 'Tidak',
                'anamnesis' => $this->answers(ExaminationForm::ANAMNESIS),
                'physical_exam' => $physical,
            ])
            ->assertSessionHasErrors(['physical_exam.paru__ronki.value' => 'Ronki wajib diisi.'])
            ->assertSessionDoesntHaveErrors('physical_exam.refleks__kpr.value');
    }

    public function test_monitoring_hides_physical_station_column(): void
    {
        $this->registeredVisit();

        $this->asStaff('DOCTOR')
            ->get('/cms/poli-mcu/monitoring')
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/poli-mcu/monitoring')
                ->where('stations', fn ($stations) => collect($stations)->pluck('code')->all() === ['LAB', 'RAD']));
    }

    public function test_resume_suggests_decision_and_issues_certificate(): void
    {
        $visit = $this->registeredVisit();
        $visit->stations()->update(['status' => StationStatus::Done, 'flag' => ResultFlag::Normal, 'result' => 'Normal']);
        // Tes narkoba termasuk stasiun Lab; hasil kritis hanya disarankan Unfit sementara, dokter yang memutuskan.
        $visit->stations()->where('station', McuStation::Laboratory)->update(['flag' => ResultFlag::Critical, 'result' => 'THC positif']);

        $this->asStaff('DOCTOR')
            ->get("/cms/poli-mcu/resume/{$visit->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/poli-mcu/resume')
                ->where('visit.suggestion.decision', FitStatus::TemporaryUnfit->value));

        $this->asStaff('DOCTOR')->post("/cms/poli-mcu/resume/{$visit->id}", [
            'decision' => FitStatus::Unfit->value,
            'restrictions' => ['Tidak mengoperasikan alat berat'],
            'notes' => 'Evaluasi lanjutan.',
            'follow_up_poli' => 'Poli Umum',
        ])->assertRedirect();

        $visit->refresh();
        $this->assertSame(VisitStatus::Done, $visit->status);
        $this->assertSame(FitStatus::Unfit, $visit->fitToWork->decision);
        $this->assertSame(today()->addDays(7)->toDateString(), $visit->fitToWork->follow_up_date->toDateString());
        $this->assertMatchesRegularExpression('#^MCU/KMU/\d{4}/\d{2}/0001$#', $visit->fitToWork->certificate_number);

        $this->asStaff('DOCTOR')->get("/cms/poli-mcu/sertifikat/{$visit->id}")->assertOk();
    }

    public function test_resume_is_blocked_while_stations_are_unfinished(): void
    {
        $visit = $this->registeredVisit();

        $this->asStaff('DOCTOR')
            ->post("/cms/poli-mcu/resume/{$visit->id}", ['decision' => FitStatus::Fit->value])
            ->assertSessionHasErrors('decision');
    }

    public function test_billing_issues_invoice_for_finished_visits_and_marks_it_paid(): void
    {
        $visit = $this->registeredVisit();
        $visit->update(['status' => VisitStatus::Done, 'finished_at' => now()]);
        $period = now()->format('Y-m');

        $this->asStaff('FINANCE')
            ->get("/cms/front-office/billing?period={$period}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('pending.0.companyName', 'PT.A')
                ->where('pending.0.total', 1100000));

        $this->asStaff('FINANCE')->post('/cms/front-office/billing', ['company_ids' => [1], 'period' => $period])->assertRedirect();

        $invoice = CompanyInvoice::sole();
        $this->assertSame($invoice->id, $visit->fresh()->company_invoice_id);
        $this->assertSame('1100000.00', $invoice->total);

        $this->asStaff('FINANCE')->patch("/cms/front-office/billing/{$invoice->id}/lunas", ['paid_at' => today()->toDateString()]);
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
    }

    public function test_patient_billing_lists_individual_mcu_and_general_visits_but_not_company_mcu(): void
    {
        $individual = $this->patientBilledVisit(['patient_name' => 'Budi Perorangan', 'package_price' => 900000, 'treadmill_price' => 500000]);
        $general = $this->patientBilledVisit(['patient_name' => 'Citra Umum', 'purpose' => VisitPurpose::General, 'mcu_package_name' => null, 'package_price' => null, 'consultation_fee' => 100000]);
        $this->patientBilledVisit(['patient_name' => 'Karyawan PT', 'company_id' => 1, 'company_name' => 'PT.A', 'package_price' => 1100000]);
        $this->patientBilledVisit(['patient_name' => 'Belum Diverifikasi', 'status' => VisitStatus::WaitingRegistration, 'package_price' => 900000]);

        $this->asStaff('FINANCE')
            ->get('/cms/front-office/billing/pasien?period='.now()->format('Y-m'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/front-office/billing/patients')
                ->has('unpaid', 2)
                ->where('unpaid', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$individual->id, $general->id])->sort()->values()->all())
                ->where('unpaid', fn ($rows) => collect($rows)->firstWhere('id', $individual->id)['total'] == 1400000)
                ->has('paid', 0));
    }

    public function test_receiving_patient_payment_issues_receipt_once(): void
    {
        $visit = $this->patientBilledVisit(['package_price' => 900000]);

        $this->asStaff('FINANCE')
            ->patch("/cms/front-office/billing/pasien/{$visit->id}/lunas", ['payment_method' => 'QRIS'])
            ->assertRedirect("/cms/front-office/billing/pasien/{$visit->id}/kwitansi");

        $visit->refresh();
        $this->assertSame('KWT/KMU/'.now()->format('Y/m').'/001', $visit->receipt_number);
        $this->assertSame(PaymentMethod::Qris, $visit->payment_method);
        $this->assertSame('Petugas Uji', $visit->paid_by);

        $this->asStaff('FINANCE')
            ->get("/cms/front-office/billing/pasien/{$visit->id}/kwitansi")
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/front-office/billing/receipt')
                ->where('receipt.total', 900000)
                ->where('receipt.paymentMethod', 'QRIS'));

        $this->asStaff('FINANCE')
            ->patch("/cms/front-office/billing/pasien/{$visit->id}/lunas", ['payment_method' => 'CASH'])
            ->assertSessionHasErrors('payment_method');
        $this->assertSame(PaymentMethod::Qris, $visit->fresh()->payment_method);
    }

    public function test_company_mcu_visit_cannot_be_paid_as_patient_and_unpaid_receipt_is_hidden(): void
    {
        $companyVisit = $this->patientBilledVisit(['company_id' => 1, 'company_name' => 'PT.A', 'package_price' => 1100000]);
        $unpaid = $this->patientBilledVisit(['package_price' => 900000]);

        $this->asStaff('FINANCE')->patch("/cms/front-office/billing/pasien/{$companyVisit->id}/lunas", ['payment_method' => 'CASH'])->assertNotFound();
        $this->asStaff('FINANCE')->get("/cms/front-office/billing/pasien/{$unpaid->id}/kwitansi")->assertNotFound();
        $this->assertNull($companyVisit->fresh()->paid_at);
    }

    public function test_every_role_home_shows_the_patient_board(): void
    {
        $visit = $this->registeredVisit();
        ControlSchedule::factory()->create(['patient_name' => 'Pasien Kontrol']);

        foreach (['REGISTRATION' => '/cms/front-office', 'DOCTOR' => '/cms/poli-mcu'] as $role => $url) {
            $this->asStaff($role)
                ->get($url)
                ->assertInertia(fn (Assert $page) => $page
                    ->where('board.queue.0.id', $visit->id)
                    ->where('board.queue.0.unit', 'Pemeriksaan Fisik')
                    ->where('board.controls.0.patientName', 'Pasien Kontrol')
                    ->where('board.controls.0.status', 'SCHEDULED'));
        }

        $this->asStaff('DOCTOR')->get('/cms/poli-umum')->assertInertia(fn (Assert $page) => $page->has('board.controls', 1));
    }

    public function test_adding_control_uses_the_patients_latest_visit_data(): void
    {
        $this->patientBilledVisit(['patient_id' => 7, 'patient_name' => 'Andi Pratama', 'medical_record_number' => 'RM-1', 'phone' => '0812']);

        $this->asStaff('REGISTRATION')
            ->getJson('/cms/kontrol/pasien?q=andi')
            ->assertJsonPath('data.0.id', 7)
            ->assertJsonPath('data.0.medicalRecordNumber', 'RM-1');

        $this->asStaff('REGISTRATION')
            ->post('/cms/kontrol', ['patient_id' => 7, 'poli' => 'Poli Jantung', 'control_date' => today()->addDays(3)->toDateString(), 'reason' => 'Kontrol EKG'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $schedule = ControlSchedule::sole();
        $this->assertSame('Andi Pratama', $schedule->patient_name);
        $this->assertSame('0812', $schedule->phone);
        $this->assertSame(ControlSchedule::SOURCE_MANUAL, $schedule->source);

        $this->asStaff('REGISTRATION')
            ->post('/cms/kontrol', ['patient_id' => 7, 'poli' => 'Poli Jantung', 'control_date' => today()->subDay()->toDateString()])
            ->assertSessionHasErrors('control_date');
    }

    public function test_control_check_in_creates_a_control_queue_for_the_general_doctor(): void
    {
        $this->patientBilledVisit(['patient_id' => 7, 'patient_name' => 'Andi Pratama', 'nik' => '7324011505900003']);
        $schedule = ControlSchedule::factory()->create(['patient_id' => 7, 'patient_name' => 'Andi Pratama', 'poli' => 'Poli Penyakit Dalam']);

        $this->asStaff('REGISTRATION')->post("/cms/kontrol/{$schedule->id}/check-in")->assertRedirect()->assertSessionHasNoErrors();

        $visit = PatientVisit::query()->where('purpose', VisitPurpose::Control)->sole();
        $this->assertSame('K-001', $visit->queue_number);
        $this->assertSame('Poli Penyakit Dalam', $visit->destination_poli);
        $this->assertSame('7324011505900003', $visit->nik);
        $this->assertSame(VisitStatus::Waiting, $visit->status);
        $this->assertSame($visit->id, $schedule->fresh()->patient_visit_id);

        $this->asStaff('DOCTOR')->get('/cms/poli-umum')->assertInertia(fn (Assert $page) => $page->where('waiting.0.id', $visit->id));
        $this->asStaff('DOCTOR')->get("/cms/poli-umum/pemeriksaan/{$visit->id}")->assertOk();

        $this->asStaff('REGISTRATION')->post("/cms/kontrol/{$schedule->id}/check-in")->assertSessionHasErrors('schedule');
        $this->asStaff('REGISTRATION')->delete("/cms/kontrol/{$schedule->id}")->assertSessionHasErrors('schedule');
        $this->assertSame(1, PatientVisit::query()->where('purpose', VisitPurpose::Control)->count());
    }

    public function test_control_for_another_day_cannot_check_in_but_can_be_cancelled(): void
    {
        $schedule = ControlSchedule::factory()->create(['control_date' => today()->addDay()]);

        $this->asStaff('REGISTRATION')->post("/cms/kontrol/{$schedule->id}/check-in")->assertSessionHasErrors('schedule');
        $this->asStaff('REGISTRATION')->delete("/cms/kontrol/{$schedule->id}")->assertRedirect();

        $this->assertModelMissing($schedule);
    }

    public function test_fit_to_work_follow_up_creates_and_removes_a_control_schedule(): void
    {
        $visit = $this->registeredVisit();
        $visit->stations()->update(['status' => StationStatus::Done]);

        $this->asStaff('DOCTOR')->post("/cms/poli-mcu/resume/{$visit->id}", ['decision' => FitStatus::Fit->value, 'follow_up_poli' => 'Poli Jantung']);

        $schedule = ControlSchedule::sole();
        $this->assertSame('Poli Jantung', $schedule->poli);
        $this->assertSame(ControlSchedule::SOURCE_FIT_TO_WORK, $schedule->source);
        $this->assertSame($visit->id, $schedule->source_visit_id);

        $this->asStaff('DOCTOR')->post("/cms/poli-mcu/resume/{$visit->id}", ['decision' => FitStatus::Fit->value]);
        $this->assertSame(0, ControlSchedule::count());
    }

    public function test_front_office_and_poli_mcu_pages_render(): void
    {
        $this->registeredVisit();

        foreach (['/cms/front-office', '/cms/front-office/antrian', '/cms/front-office/rombongan', '/cms/front-office/billing', '/cms/front-office/billing/pasien'] as $url) {
            $this->asStaff('REGISTRATION')->get($url)->assertOk();
        }

        foreach (['/cms/poli-mcu', '/cms/poli-mcu/pemeriksaan', '/cms/poli-mcu/monitoring', '/cms/poli-mcu/resume'] as $url) {
            $this->asStaff('DOCTOR')->get($url)->assertOk();
        }

        $this->asStaff('SUPER_ADMIN')->get('/cms/peta-role')->assertOk();
    }

    public function test_billing_period_is_read_from_first_day_even_at_month_end(): void
    {
        $this->travelTo(now()->setDate(2026, 3, 31));
        $visit = $this->registeredVisit();
        $visit->update(['status' => VisitStatus::Done, 'visit_date' => '2026-02-10']);

        $this->asStaff('FINANCE')
            ->get('/cms/front-office/billing?period=2026-02')
            ->assertInertia(fn (Assert $page) => $page->where('pending.0.companyName', 'PT.A'));
    }

    public function test_backend_role_sent_as_object_is_understood(): void
    {
        $this->withSession(['meidac.cms' => ['token' => 't', 'user' => ['name' => 'Petugas', 'role' => ['id' => 2, 'name' => 'REGISTRATION']]]])
            ->get('/cms')
            ->assertRedirect('/cms/front-office');
    }

    public function test_batch_check_in_is_only_allowed_on_arrival_date(): void
    {
        $batch = McuBatch::factory()->create(['scheduled_date' => today()->addDay()]);
        $participant = $batch->participants()->create(['nik' => '7324011505900003', 'full_name' => 'ANDI', 'gender' => 'L']);

        $this->asStaff('REGISTRATION')
            ->post("/cms/front-office/rombongan/{$batch->id}/peserta/{$participant->id}/hadir")
            ->assertSessionHasErrors('participant');

        $this->assertNull($participant->fresh()->arrived_at);
    }

    public function test_batch_check_in_reuses_todays_visit_instead_of_creating_a_second_queue_number(): void
    {
        $visit = $this->registeredVisit();
        $batch = McuBatch::factory()->create(['scheduled_date' => today()]);
        $participant = $batch->participants()->create(['nik' => $visit->nik, 'full_name' => 'ANDI', 'gender' => 'L']);

        $this->asStaff('REGISTRATION')
            ->post("/cms/front-office/rombongan/{$batch->id}/peserta/{$participant->id}/hadir")
            ->assertSessionHasNoErrors();

        $this->assertSame(1, PatientVisit::count());
        $this->assertSame($visit->id, $participant->fresh()->patient_visit_id);
    }

    public function test_batch_check_in_points_to_registration_when_patient_started_a_portal_visit(): void
    {
        PatientVisit::factory()->forPatient(7)->create(['nik' => '7324011505900003', 'status' => VisitStatus::WaitingRegistration]);
        $batch = McuBatch::factory()->create(['scheduled_date' => today()]);
        $participant = $batch->participants()->create(['nik' => '7324011505900003', 'full_name' => 'ANDI', 'gender' => 'L']);

        $this->asStaff('REGISTRATION')
            ->post("/cms/front-office/rombongan/{$batch->id}/peserta/{$participant->id}/hadir")
            ->assertSessionHasErrors('participant');

        $this->assertSame(1, PatientVisit::count());
        $this->assertNull($participant->fresh()->arrived_at);
    }

    public function test_every_role_can_watch_monitoring_but_only_poli_mcu_records_results(): void
    {
        $station = $this->registeredVisit()->stations->firstWhere('station', McuStation::Laboratory);

        $this->asStaff('REGISTRATION')
            ->get('/cms/poli-mcu/monitoring')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('cms/poli-mcu/monitoring')->where('canRecord', false)->has('visits', 1));

        $this->asStaff('REGISTRATION')
            ->patch("/cms/poli-mcu/monitoring/stasiun/{$station->id}", ['status' => 'DONE', 'result' => 'Normal', 'flag' => 'NORMAL'])
            ->assertForbidden();
        $this->assertSame(StationStatus::Waiting, $station->fresh()->status);

        $this->asStaff('DOCTOR')->get('/cms/poli-mcu/monitoring')->assertInertia(fn (Assert $page) => $page->where('canRecord', true));
        $this->asStaff('SUPER_ADMIN')->get('/cms/poli-mcu/monitoring')->assertInertia(fn (Assert $page) => $page->where('canRecord', true));
    }

    public function test_home_menu_badge_follows_new_data_in_its_menus(): void
    {
        $visit = $this->registeredVisit();

        $this->asStaff('DOCTOR')->getJson('/cms/nav-badges')
            ->assertJsonPath('badges./cms/poli-mcu/pemeriksaan', true)
            ->assertJsonPath('badges./cms/poli-mcu', true);

        // Membuka detail pemeriksaan menghapus titik di menu Pemeriksaan, beranda tetap bertitik.
        $this->asStaff('DOCTOR')->get("/cms/poli-mcu/pemeriksaan/{$visit->id}")->assertOk();
        $this->asStaff('DOCTOR')->getJson('/cms/nav-badges')
            ->assertJsonPath('badges./cms/poli-mcu/pemeriksaan', false)
            ->assertJsonPath('badges./cms/poli-mcu', true);

        $this->asStaff('DOCTOR')->get('/cms/poli-mcu')->assertOk();
        $this->asStaff('DOCTOR')->getJson('/cms/nav-badges')->assertJsonPath('badges./cms/poli-mcu', false);

        $this->asStaff('REGISTRATION')->getJson('/cms/nav-badges')->assertJsonPath('badges./cms/front-office', true);
    }

    public function test_poli_mcu_home_lists_physical_queue_in_queue_order(): void
    {
        $first = $this->queuedMcuVisit(1, StationStatus::Waiting);
        $second = $this->queuedMcuVisit(2, StationStatus::InProgress);

        $this->asStaff('DOCTOR')
            ->get('/cms/poli-mcu')
            ->assertInertia(fn (Assert $page) => $page
                ->where('physicalQueue.0.id', $first->id)
                ->where('physicalQueue.1.id', $second->id));
    }

    public function test_dashboards_only_show_todays_patients(): void
    {
        $today = $this->registeredVisit();
        $today->fitToWork()->create(['decision' => FitStatus::Fit, 'decided_at' => now(), 'valid_until' => today()->addYear(), 'certificate_number' => 'SKS-1']);
        $yesterday = PatientVisit::factory()->create(['status' => VisitStatus::Done, 'visit_date' => today()->subDay(), 'queue_sequence' => 1, 'queue_number' => 'A-001']);
        $yesterday->fitToWork()->create(['decision' => FitStatus::Unfit, 'decided_at' => now()->subDay(), 'valid_until' => today()->addYear(), 'certificate_number' => 'SKS-2']);

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office')
            ->assertInertia(fn (Assert $page) => $page
                ->has('board.queue', 1)
                ->where('board.queue.0.id', $today->id)
                ->where('stats.registered', 1));

        $this->asStaff('DOCTOR')
            ->get('/cms/poli-mcu')
            ->assertInertia(fn (Assert $page) => $page
                ->where('fitSummary', fn ($summary) => collect($summary)->pluck('count', 'value')->all() === collect($summary)->pluck('value')->mapWithKeys(fn ($value) => [$value => $value === FitStatus::Fit->value ? 1 : 0])->all()));

        Http::fake([self::API.'/*' => Http::response($this->envelope([]))]);

        $this->asStaff('SUPER_ADMIN')
            ->get('/cms')
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/dashboard')
                ->where('today.stats.registered', 1)
                ->where('today.stats.mcu', 1)
                ->has('board.queue', 1)
                ->where('board.queue.0.id', $today->id));
    }

    /**
     * Semua halaman CMS terbuka tanpa error untuk role yang berhak.
     */
    public function test_every_cms_page_renders_for_its_role(): void
    {
        $visit = $this->registeredVisit();
        $batch = McuBatch::factory()->create();
        $batch->participants()->create(['nik' => '7324011505900003', 'full_name' => 'ANDI', 'gender' => 'L']);

        $pages = [
            'REGISTRATION' => [
                '/cms/front-office', '/cms/front-office/pendaftaran', '/cms/front-office/pendaftaran?search=andi&patient=7',
                "/cms/front-office/pendaftaran?visit={$visit->id}", '/cms/front-office/antrian', '/cms/front-office/rombongan',
                "/cms/front-office/rombongan/{$batch->id}", '/cms/front-office/billing', "/cms/kunjungan/{$visit->id}/slip",
                "/cms/front-office/antrian/{$visit->id}/antropometri",
            ],
            'DOCTOR' => [
                '/cms/poli-mcu', '/cms/poli-mcu/pemeriksaan', "/cms/poli-mcu/pemeriksaan/{$visit->id}",
                '/cms/poli-mcu/monitoring', '/cms/poli-mcu/resume', "/cms/poli-mcu/resume/{$visit->id}",
                '/cms/poli-umum',
            ],
            'SUPER_ADMIN' => ['/cms/peta-role', '/cms/front-office', '/cms/poli-mcu', '/cms/poli-umum'],
        ];

        foreach ($pages as $role => $urls) {
            foreach ($urls as $url) {
                $this->asStaff($role)->get($url)->assertOk();
            }
        }

        $this->asStaff('REGISTRATION')->get('/cms/front-office/rombongan/template')->assertOk()->assertDownload('template-rombongan-mcu.csv');
    }

    private function registeredVisit(): PatientVisit
    {
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $this->mcuRegistration());

        return PatientVisit::with('stations')->sole();
    }

    private function queuedMcuVisit(int $sequence, StationStatus $physicalStatus): PatientVisit
    {
        $visit = PatientVisit::factory()->create([
            'status' => VisitStatus::Waiting,
            'queue_sequence' => $sequence,
            'queue_number' => sprintf('M-%03d', $sequence),
            'registered_at' => now()->subMinutes(10 - $sequence),
        ]);
        $visit->stations()->create(['station' => McuStation::Physical, 'sequence' => 1, 'status' => $physicalStatus]);

        return $visit;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function patientBilledVisit(array $attributes = []): PatientVisit
    {
        return PatientVisit::factory()->create([
            'status' => VisitStatus::Done,
            'mcu_package_name' => 'KMU01 CAV MALE',
            'registered_at' => now(),
            ...$attributes,
        ]);
    }

    private function asStaff(string $role): self
    {
        return $this->withSession(['meidac.cms' => ['token' => 'cms-token', 'user' => ['id' => 2, 'name' => 'Petugas Uji', 'role' => $role]]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mcuRegistration(): array
    {
        return [
            'patient_id' => 7,
            'fullName' => 'Andi Pratama',
            'nik' => '7324011505900003',
            'phone' => '081234567890',
            'address' => 'Jl. Melati 15',
            'position' => 'Operator Dump Truck',
            'mcu_type' => 'ANNUAL',
            'mcu_package_id' => 1,
            'work_area' => 'SURFACE',
            'include_treadmill' => false,
            ...$this->measurements(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function measurements(): array
    {
        return ['height_cm' => 170, 'weight_kg' => 90, 'waist_cm' => 95, 'systolic' => 145, 'diastolic' => 92, 'pulse' => 80];
    }

    /**
     * Jawaban awal formulir Poli MCU (item wajib normal), dengan kunci input form.
     *
     * @return array<string, array{value: string|null, side: string|null, note: string|null}>
     */
    private function answers(string $group): array
    {
        $form = app(ExaminationForm::class);

        return collect($form->defaults($group, 'L'))->mapWithKeys(fn (array $answer, string $key) => [$form->inputKey($key) => $answer])->all();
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
     * @return array<string, mixed>
     */
    private function envelope(mixed $data): array
    {
        return ['success' => true, 'message' => 'OK', 'data' => $data];
    }
}
