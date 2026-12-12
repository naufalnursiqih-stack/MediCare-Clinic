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
use App\Models\ConsentTemplate;
use App\Models\ControlSchedule;
use App\Models\FitToWorkResult;
use App\Models\McuBatch;
use App\Models\McuPackageAddon;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Models\TrashedPatient;
use App\Models\VisitStation;
use App\Services\Billing\InvoiceBuilder;
use App\Services\Clinic\DynamicQueue;
use App\Services\Mcu\ExaminationForm;
use App\Services\Mcu\McuPackageCatalog;
use App\Services\Mcu\VisitRegistrar;
use App\Support\ArrivalCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Alur Front Office → Poli MCU → Billing dengan backend MEIDAC dipalsukan.
 */
class ClinicWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://meidac-api.test/api/v1';

    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=';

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
        $response->assertRedirect("/cms/front-office/kunjungan/{$visit->id}/consent");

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
        // Pasien uji lahir 1990 (36 tahun): di bawah batas treadmill 40 tahun.
        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?patient=7')
            ->assertInertia(fn (Assert $page) => $page
                ->where('patient.fullName', 'Andi Pratama')
                ->where('patient.address', 'Jl. Melati 15')
                ->where('treadmill.suggested', false)
                ->where('treadmill.minAge', 40)
                ->where('treadmill.price', 500000)
                ->where('measurements.height_cm', ''));

        $this->assertTrue(VisitRegistrar::suggestsTreadmill(now()->subYears(40)->toDateString()));
        $this->assertFalse(VisitRegistrar::suggestsTreadmill(now()->subYears(39)->toDateString()));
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

    public function test_treadmill_item_in_package_content_is_ignored_and_treadmill_is_always_a_paid_addon(): void
    {
        // Paket 1 terlanjur berisi item treadmill di checklist; treadmill tetap hanya lewat centang tambahan FO (L5).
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
                'examinations' => [
                    ['name' => 'Treadmill Test', 'category' => ['name' => 'Treadmill', 'unit' => ['name' => 'TREADMILL']]],
                    ['name' => 'Leukosit', 'category' => ['name' => 'Hematologi Rutin', 'unit' => ['name' => 'LABORATORIUM']]],
                ],
            ])),
            self::API.'/mcu-packages*' => Http::response($this->envelope([])),
        ]);
        McuPackageAddon::factory()->create(['mcu_package_id' => 1, 'treadmill_price' => 450000]);

        // Tidak dicentang: tidak ada stasiun treadmill walau item treadmill ada di isi paket.
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', [...$this->mcuRegistration(), 'include_treadmill' => false]);
        $visit = PatientVisit::sole();
        $this->assertFalse($visit->includes_treadmill);
        $this->assertFalse($visit->stations()->where('station', McuStation::Treadmill)->exists());
        $this->assertSame(1100000.0, $visit->totalPrice());

        // Dicentang: stasiun treadmill ditambahkan dan harganya ditagihkan.
        $visit->stations()->delete();
        $visit->delete();
        $this->travel(20)->seconds();
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', [...$this->mcuRegistration(), 'include_treadmill' => true]);
        $visit = PatientVisit::sole();
        $this->assertTrue($visit->includes_treadmill);
        $this->assertTrue($visit->stations()->where('station', McuStation::Treadmill)->exists());
        $this->assertSame(1550000.0, $visit->totalPrice());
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

    public function test_front_office_registration_gives_queue_number_then_consent_and_struk_and_vitals_when_called(): void
    {
        $payload = collect($this->mcuRegistration())->except(array_keys($this->measurements()))->all();

        // 1. Pilih tujuan & paket: nomor antrean keluar, lanjut tanda tangan persetujuan.
        $response = $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $payload);
        $visit = PatientVisit::with('stations')->sole();
        $response->assertRedirect("/cms/front-office/kunjungan/{$visit->id}/consent");
        $this->assertSame('M-001', $visit->queue_number);
        $this->assertTrue($visit->intake_pending);

        // 2. Persetujuan ditandatangani → struk antrean dicetak, pasien menunggu tanda vital.
        $this->asStaff('REGISTRATION')
            ->post("/cms/front-office/kunjungan/{$visit->id}/consent", ['agreements' => ['mcu' => true, 'hiv' => true, 'narkoba' => true, 'pelepasan' => true], 'signature' => self::SIGNATURE])
            ->assertRedirect("/cms/kunjungan/{$visit->id}/slip");
        $this->assertTrue($visit->refresh()->intake_pending);

        // Stasiun belum boleh memanggil sebelum tanda vital.
        $lab = $visit->stations->firstWhere('station', McuStation::Laboratory)->load('visit.stations');
        $this->assertSame('Menunggu tanda vital & persetujuan', app(DynamicQueue::class)->blockReason($lab));

        // 3. Dipanggil ke meja tanda vital, diukur → kembali ke Antrian, stasiun boleh memanggil.
        $this->asStaff('REGISTRATION')->post("/cms/front-office/antrian/{$visit->id}/panggil-vital")->assertRedirect();
        $this->assertNotNull($visit->refresh()->vitals_called_at);

        $this->asStaff('REGISTRATION')
            ->put("/cms/front-office/antrian/{$visit->id}/antropometri", $this->measurements())
            ->assertRedirect('/cms/front-office/antrian');

        $this->assertFalse($visit->refresh()->intake_pending);
        $this->assertNull(app(DynamicQueue::class)->blockReason($lab->refresh()->load('visit.stations')));
    }

    public function test_front_office_registering_a_new_patient_returns_to_registration_without_patient_login(): void
    {
        Http::fake([self::API.'/patients/register' => Http::response($this->envelope(['message' => 'ok']), 201)]);

        // Petugas FO mengisi /register: tidak login sebagai pasien, langsung kembali ke Pendaftaran dengan pasien terpilih.
        $this->asStaff('REGISTRATION')
            ->post('/register', [
                'fullName' => 'Andi Pratama', 'nik' => '7324011505900003', 'birthPlace' => 'Makassar', 'birthDate' => '1990-05-15', 'gender' => 'L',
                'nationality' => 'Indonesia', 'address' => 'Jl. Melati 15', 'provinceId' => '73', 'provinceName' => 'Sulsel', 'regencyId' => '7371',
                'regencyName' => 'Makassar', 'districtId' => '737101', 'districtName' => 'Mariso', 'villageId' => '7371011001', 'villageName' => 'Bontorannu',
                'phone' => '081234567890', 'email' => 'uji01@meidac.test', 'companySelection' => 'Lainnya', 'companyNameOther' => 'PT Uji',
                'position' => 'Operator', 'password' => 'rahasia123', 'confirmPassword' => 'rahasia123',
            ])
            ->assertRedirect('/cms/front-office/pendaftaran?patient=7');

        $this->assertNull(session('meidac.patient'));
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

    public function test_walk_in_signs_consent_on_the_front_office_screen(): void
    {
        $visit = $this->registeredVisit();
        $this->assertFalse($visit->hasConsented());

        $this->asStaff('REGISTRATION')
            ->get("/cms/front-office/kunjungan/{$visit->id}/consent")
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/front-office/consent')
                ->where('documents', fn ($documents) => collect($documents)->pluck('key')->all() === ['mcu', 'hiv', 'narkoba', 'pelepasan'])
                ->where('canReturnToPatient', false));

        $this->asStaff('REGISTRATION')
            ->post("/cms/front-office/kunjungan/{$visit->id}/consent", ['agreements' => ['mcu' => true, 'hiv' => true, 'narkoba' => true], 'signature' => self::SIGNATURE])
            ->assertSessionHasErrors('agreements.pelepasan');

        $this->asStaff('REGISTRATION')
            ->post("/cms/front-office/kunjungan/{$visit->id}/consent", ['agreements' => ['mcu' => true, 'hiv' => true, 'narkoba' => true, 'pelepasan' => true], 'signature' => self::SIGNATURE])
            ->assertRedirect("/cms/kunjungan/{$visit->id}/slip");

        $visit->refresh();
        $this->assertTrue($visit->hasConsented());
        $this->assertSame(VisitStatus::Waiting, $visit->status);
        $this->assertSame('FRONT_OFFICE', $visit->consents()->where('document', 'mcu')->value('signed_via'));
        $this->assertSame('Petugas Uji', $visit->consents()->where('document', 'mcu')->value('decided_by'));
    }

    public function test_front_office_handles_a_patient_with_consent_questions(): void
    {
        $visit = PatientVisit::factory()->create(['status' => VisitStatus::ConsentQuestion, 'patient_name' => 'Andi Pratama']);

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran')
            ->assertInertia(fn (Assert $page) => $page->has('consentQuestions', 1)->where('consentQuestions.0.id', $visit->id));

        // Kembalikan ke pasien: pasien mengisi ulang di HP.
        $this->asStaff('REGISTRATION')->post("/cms/front-office/kunjungan/{$visit->id}/consent/kembalikan", ['note' => 'Sudah dijelaskan'])->assertRedirect();
        $this->assertSame(VisitStatus::WaitingConsent, $visit->fresh()->status);

        // Batal wajib beralasan.
        $this->asStaff('REGISTRATION')->post("/cms/front-office/kunjungan/{$visit->id}/batal")->assertSessionHasErrors('note');
        $this->asStaff('REGISTRATION')->post("/cms/front-office/kunjungan/{$visit->id}/batal", ['note' => 'Pasien tetap menolak'])->assertRedirect();
        $this->assertSame(VisitStatus::Cancelled, $visit->fresh()->status);

        $this->assertSame(['CANCELLED', 'RETURNED'], $visit->consentLogs()->pluck('action')->all());
    }

    public function test_front_office_can_mark_a_portal_visit_as_arrived_and_show_the_daily_qr(): void
    {
        $late = PatientVisit::factory()->create(['status' => VisitStatus::WaitingRegistration, 'consented_at' => now()]);
        $first = PatientVisit::factory()->create(['status' => VisitStatus::WaitingRegistration, 'consented_at' => now()->subHour()]);

        $this->asStaff('REGISTRATION')->post("/cms/front-office/kunjungan/{$late->id}/hadir")->assertRedirect();
        $this->assertSame('M-001', $late->refresh()->queue_number);
        $this->assertNull($first->refresh()->queue_number);

        // Yang sudah tiba tampil di atas.
        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran')
            ->assertInertia(fn (Assert $page) => $page->where('portalVisits.0.id', $late->id)->where('portalVisits.1.arrivedAt', null));

        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/qr-kedatangan')
            ->assertInertia(fn (Assert $page) => $page->component('cms/front-office/arrival-qr')->where('url', ArrivalCode::url()));

        // Kunjungan yang belum lengkap persetujuannya tidak bisa ditandai hadir.
        $pending = PatientVisit::factory()->create(['status' => VisitStatus::WaitingConsent]);
        $this->asStaff('REGISTRATION')->post("/cms/front-office/kunjungan/{$pending->id}/hadir");
        $this->assertNull($pending->refresh()->queue_number);
    }

    public function test_registration_fails_loudly_when_package_contents_cannot_be_mapped(): void
    {
        // Paket 2 tidak berisi pemeriksaan yang dikenali: pendaftaran ditolak, bukan memakai rute cadangan.
        $this->asStaff('REGISTRATION')
            ->post('/cms/front-office/pendaftaran', [...$this->mcuRegistration(), 'mcu_package_id' => 2])
            ->assertSessionHasErrors('mcu_package_id');
        $this->assertSame(0, PatientVisit::count());
    }

    public function test_station_route_uses_backend_unit_code_and_rejects_backend_failure(): void
    {
        Http::swap(new HttpFactory(app('events')));
        Http::fake([
            self::API.'/mcu-packages/5' => Http::response($this->envelope(['id' => 5, 'examinations' => [
                ['name' => 'Pemeriksaan X', 'category' => ['name' => 'Kategori', 'unit' => ['code' => 'aud', 'name' => 'Unit Pendengaran']]],
            ]])),
            self::API.'/mcu-packages/6' => Http::response(['success' => false, 'message' => 'Error'], 500),
        ]);

        $this->assertSame([McuStation::Physical, McuStation::Audiometry], app(McuPackageCatalog::class)->stationsFor(5));

        $this->expectException(ValidationException::class);
        app(McuPackageCatalog::class)->stationsFor(6);
    }

    public function test_super_user_trashes_restores_and_purges_a_patient_and_cancels_unpaid_invoice(): void
    {
        $active = PatientVisit::factory()->forPatient(7)->create(['status' => VisitStatus::Waiting]);

        // Masih ada kunjungan aktif hari ini: ditolak.
        $this->asStaff('SUPER_ADMIN')->post('/cms/patients/7/sampah', ['reason' => 'data uji'])->assertRedirect('/cms/patients/7');
        $this->assertFalse(TrashedPatient::isTrashed(7));

        $active->update(['status' => VisitStatus::Done]);
        $this->asStaff('REGISTRATION')->post('/cms/patients/7/sampah', ['reason' => 'data uji'])->assertForbidden();
        $this->asStaff('SUPER_ADMIN')->post('/cms/patients/7/sampah', ['reason' => 'data uji'])->assertRedirect('/cms/patients');
        $this->assertTrue(TrashedPatient::isTrashed(7));

        // Tersembunyi dari daftar pasien, detail, dan pendaftaran FO.
        $this->asStaff('SUPER_ADMIN')->get('/cms/patients')->assertInertia(fn (Assert $page) => $page->has('patients.items', 0));
        $this->asStaff('SUPER_ADMIN')->get('/cms/patients/7')->assertNotFound();
        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?search=andi&patient=7')
            ->assertInertia(fn (Assert $page) => $page->where('patient', null)->has('searchResults', 0));

        // Pulihkan lalu buang lagi.
        $this->asStaff('SUPER_ADMIN')->post('/cms/sampah-pasien/7/pulihkan')->assertRedirect('/cms/sampah-pasien');
        $this->assertFalse(TrashedPatient::isTrashed(7));
        $this->asStaff('SUPER_ADMIN')->post('/cms/patients/7/sampah', ['reason' => 'pasien ganda']);

        // Kunjungan sudah masuk invoice: hapus permanen ditolak sampai invoice dibatalkan.
        $invoice = CompanyInvoice::query()->create([
            'number' => 'INV/KMU/2026/12/0009', 'company_id' => 1, 'company_name' => 'PT. A', 'period' => '2026-12',
            'lines' => [], 'participants_count' => 1, 'total' => 100000, 'status' => InvoiceStatus::Issued,
            'issued_at' => now(), 'due_at' => now()->addDays(30),
        ]);
        // Seperti saat invoice diterbitkan (kolom ini tidak bisa diisi lewat form).
        PatientVisit::query()->whereKey($active->id)->update(['company_invoice_id' => $invoice->id]);

        $this->asStaff('SUPER_ADMIN')->delete('/cms/sampah-pasien/7', ['confirm' => 'HAPUS'])->assertRedirect('/cms/sampah-pasien');
        $this->assertSame(1, PatientVisit::query()->where('patient_id', 7)->count());

        $this->asStaff('FINANCE')->delete("/cms/front-office/billing/{$invoice->id}")->assertRedirect('/cms/front-office/billing');
        $this->assertNull(CompanyInvoice::find($invoice->id));
        $this->assertNull($active->refresh()->company_invoice_id);

        // Salah ketik kata konfirmasi: tidak ada yang dihapus.
        $this->asStaff('SUPER_ADMIN')->delete('/cms/sampah-pasien/7', ['confirm' => 'hapus']);
        $this->assertSame(1, PatientVisit::query()->where('patient_id', 7)->count());

        $this->asStaff('SUPER_ADMIN')->delete('/cms/sampah-pasien/7', ['confirm' => 'HAPUS'])->assertRedirect('/cms/sampah-pasien');
        $this->assertSame(0, PatientVisit::query()->where('patient_id', 7)->count());
        $this->assertNotNull(TrashedPatient::query()->where('patient_id', 7)->value('purged_at'));

        // NIK dilepas di backend (diganti NIK penanda) agar bisa dipakai daftar lagi; NIK asli dicatat di sini.
        $trashed = TrashedPatient::query()->where('patient_id', 7)->sole();
        $this->assertNotNull($trashed->nik_released_at);
        $this->assertSame('7324011505900003', $trashed->original_nik);
        Http::assertSent(fn ($request) => $request->method() === 'PATCH' && $request->url() === self::API.'/cms/patients/7'
            && $request['nik'] === '0000000000000007' && str_starts_with($request['fullName'], '[DIHAPUS] '));

        // Setelah hapus permanen: hilang dari halaman Sampah, tetap tersembunyi, dan tidak bisa dipulihkan.
        $this->asStaff('SUPER_ADMIN')->get('/cms/sampah-pasien')->assertInertia(fn (Assert $page) => $page->has('patients', 0));
        $this->assertTrue(TrashedPatient::isTrashed(7));
        $this->asStaff('SUPER_ADMIN')->post('/cms/sampah-pasien/7/pulihkan')->assertNotFound();
    }

    public function test_niks_of_patients_purged_earlier_can_be_released_from_the_trash_page(): void
    {
        TrashedPatient::query()->create(['patient_id' => 7, 'name' => 'Andi Pratama', 'reason' => 'Data uji', 'purged_at' => now()]);

        $this->asStaff('SUPER_ADMIN')->get('/cms/sampah-pasien')->assertInertia(fn (Assert $page) => $page->where('nikToRelease', 1));
        $this->asStaff('REGISTRATION')->post('/cms/sampah-pasien/lepas-nik')->assertForbidden();
        $this->asStaff('SUPER_ADMIN')->post('/cms/sampah-pasien/lepas-nik')->assertRedirect('/cms/sampah-pasien');

        $this->assertNotNull(TrashedPatient::query()->where('patient_id', 7)->value('nik_released_at'));
        $this->asStaff('SUPER_ADMIN')->get('/cms/sampah-pasien')->assertInertia(fn (Assert $page) => $page->where('nikToRelease', 0));
    }

    public function test_paid_invoice_cannot_be_cancelled_and_test_data_can_be_wiped_from_the_terminal(): void
    {
        $invoice = CompanyInvoice::query()->create([
            'number' => 'INV/KMU/2026/12/0010', 'company_id' => 1, 'company_name' => 'PT. A', 'period' => '2026-12',
            'lines' => [], 'participants_count' => 1, 'total' => 100000, 'status' => InvoiceStatus::Paid,
            'issued_at' => now(), 'due_at' => now()->addDays(30), 'paid_at' => now(),
        ]);
        $this->asStaff('FINANCE')->delete("/cms/front-office/billing/{$invoice->id}")->assertRedirect("/cms/front-office/billing/{$invoice->id}");
        $this->assertNotNull(CompanyInvoice::find($invoice->id));

        PatientVisit::factory()->forPatient(7)->create(['status' => VisitStatus::Done, 'company_invoice_id' => $invoice->id]);

        $this->artisan('meidac:bersihkan-data-uji')->expectsQuestion('Ketik BERSIHKAN untuk melanjutkan', 'tidak')->assertSuccessful();
        $this->assertSame(1, PatientVisit::count());

        // Sampah Pasien tidak ikut dikosongkan: tanpa catatan ini pasien uji muncul lagi di pencarian.
        TrashedPatient::query()->create(['patient_id' => 99, 'name' => 'PASIEN UJI', 'reason' => 'Data uji', 'purged_at' => now()]);
        $this->artisan('meidac:bersihkan-data-uji')->expectsQuestion('Ketik BERSIHKAN untuk melanjutkan', 'BERSIHKAN')->assertSuccessful();
        $this->assertTrue(TrashedPatient::isTrashed(99));
        $this->assertSame(0, PatientVisit::count());
        $this->assertSame(0, CompanyInvoice::count());
    }

    public function test_front_office_customises_examinations_and_price_for_one_patient(): void
    {
        Http::swap(new HttpFactory(app('events')));
        Http::fake([
            self::API.'/cms/patients/7' => Http::response($this->envelope($this->patient())),
            self::API.'/cms/patients*' => Http::response([...$this->envelope([$this->patient()]), 'meta' => ['page' => 1, 'limit' => 8, 'total' => 1, 'totalPages' => 1]]),
            self::API.'/companies/1/mcu-packages' => Http::response($this->envelope([
                ['mcuPackageId' => 1, 'customPrice' => 1100000, 'status' => 'ACTIVE', 'mcuPackage' => ['id' => 1, 'code' => 'KMU01', 'name' => 'KMU01 CAV MALE', 'price' => 1250000]],
            ])),
            self::API.'/mcu-packages/1' => Http::response($this->envelope([
                'id' => 1,
                'examinations' => [
                    ['id' => 101, 'name' => 'Leukosit', 'category' => ['name' => 'Hematologi Rutin', 'unit' => ['name' => 'LABORATORIUM']]],
                    ['id' => 102, 'name' => 'Tes Kehamilan (hCG)', 'category' => ['name' => 'Urinalisa', 'unit' => ['name' => 'LABORATORIUM']]],
                    ['id' => 103, 'name' => 'Anti HIV', 'category' => ['name' => 'Imunoserologi', 'unit' => ['name' => 'LABORATORIUM']]],
                    ['id' => 104, 'name' => 'Thorax PA', 'category' => ['name' => 'Thoraks', 'unit' => ['name' => 'RADIOLOGI']]],
                ],
            ])),
            self::API.'/mcu-packages*' => Http::response($this->envelope([])),
            self::API.'/examinations/grouped*' => Http::response($this->envelope([
                ['id' => 1, 'name' => 'LABORATORIUM', 'categories' => [
                    ['id' => 2, 'name' => 'Hematologi Rutin', 'examinations' => [['id' => 101, 'name' => 'Leukosit', 'checked' => true]]],
                    ['id' => 3, 'name' => 'Kimia Darah', 'examinations' => [['id' => 105, 'name' => 'HbA1c', 'checked' => false]]],
                ]],
            ])),
        ]);

        // Paket utama tidak berubah; FO mengurangi HIV, menambah HbA1c, dan mengubah harga dengan alasan.
        $payload = [...$this->mcuRegistration(), 'examination_ids' => [101, 102, 104, 105], 'custom_price' => 1300000];
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $payload)->assertSessionHasErrors('price_change_reason');

        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', [...$payload, 'price_change_reason' => 'Tambahan HbA1c atas permintaan perusahaan']);

        $visit = PatientVisit::sole();
        $names = array_column($visit->examinations, 'name');
        // Pasien laki-laki: tes kehamilan otomatis tidak ikut (FO-3).
        $this->assertSame(['Leukosit', 'Thorax PA', 'HbA1c'], $names);
        $this->assertSame(['added' => ['HbA1c'], 'removed' => ['Anti HIV']], $visit->examination_changes);
        $this->assertSame('1300000.00', $visit->package_price);
        $this->assertSame('1100000.00', $visit->original_package_price);
        $this->assertSame([McuStation::Physical, McuStation::Laboratory, McuStation::Radiology], $visit->stations->pluck('station')->all());

        // Form Lab memakai isi pemeriksaan kunjungan ini.
        $this->assertSame(['Leukosit', 'HbA1c'], array_column(app(McuPackageCatalog::class)->visitExaminationsFor($visit, McuStation::Laboratory), 'name'));

        // Alasan perubahan harga tampil di invoice, nama petugas tidak.
        $item = InvoiceBuilder::items(collect([$visit]))[0];
        $this->assertSame('Tambahan HbA1c atas permintaan perusahaan', $item['note']);

        // FO-2: consent HIV tidak diteruskan karena pemeriksaannya dikurangi; consent umum diteruskan; FO bisa mengubah.
        $this->asStaff('REGISTRATION')->post("/cms/front-office/kunjungan/{$visit->id}/consent", [
            'agreements' => ['mcu' => true, 'hiv' => true, 'narkoba' => true, 'pelepasan' => true],
            'signature' => self::SIGNATURE,
        ]);
        $this->assertTrue((bool) $visit->consents()->where('document', 'mcu')->value('forwarded_to_resume'));
        $this->assertFalse((bool) $visit->consents()->where('document', 'hiv')->value('forwarded_to_resume'));

        $this->asStaff('REGISTRATION')->patch("/cms/front-office/kunjungan/{$visit->id}/consent/hiv/resume", ['forwarded' => true])->assertRedirect();
        $this->assertTrue((bool) $visit->consents()->where('document', 'hiv')->value('forwarded_to_resume'));
    }

    public function test_patient_billed_temporarily_can_be_moved_to_a_newly_registered_company(): void
    {
        Http::fake([self::API.'/companies/5' => Http::response($this->envelope(['id' => 5, 'name' => 'PT. Kontraktor Baru', 'status' => 'ACTIVE']))]);
        $visit = PatientVisit::factory()->forPatient(7)->create([
            'status' => VisitStatus::Done, 'company_id' => null, 'company_name' => 'PT KB (belum terdaftar)', 'package_price' => 900000,
        ]);

        $this->asStaff('REGISTRATION')->patch("/cms/front-office/billing/pasien/{$visit->id}/perusahaan", ['company_id' => 5])->assertRedirect();

        $visit->refresh();
        $this->assertSame(5, $visit->company_id);
        $this->assertSame('PT. Kontraktor Baru', $visit->company_name);
        $this->assertFalse($visit->is_self_pay);
        $this->assertSame('900000.00', $visit->package_price);

        // Sudah terkait perusahaan: tidak bisa dipindah lagi.
        $this->asStaff('REGISTRATION')->patch("/cms/front-office/billing/pasien/{$visit->id}/perusahaan", ['company_id' => 5])->assertSessionHasErrors('company_id');
    }

    public function test_question_visit_can_be_signed_at_front_office_and_gets_a_queue_number(): void
    {
        $visit = PatientVisit::factory()->create(['status' => VisitStatus::ConsentQuestion]);

        $this->asStaff('REGISTRATION')
            ->post("/cms/front-office/kunjungan/{$visit->id}/consent", ['agreements' => ['mcu' => true, 'hiv' => true, 'narkoba' => true, 'pelepasan' => true], 'signature' => self::SIGNATURE])
            ->assertRedirect("/cms/front-office/pendaftaran?visit={$visit->id}");

        $visit->refresh();
        $this->assertSame(VisitStatus::WaitingRegistration, $visit->status);
        $this->assertSame('M-001', $visit->queue_number);
        $this->assertSame('SIGNED_AT_FO', $visit->consentLogs()->value('action'));
    }

    public function test_super_user_edits_consent_as_a_new_version(): void
    {
        $this->asStaff('SUPER_ADMIN')->get('/cms/consent')->assertInertia(fn (Assert $page) => $page->component('cms/consents/index')->has('templates', 5));
        $this->asStaff('REGISTRATION')->get('/cms/consent')->assertForbidden();

        $original = ConsentTemplate::latest('hiv');
        $payload = [
            'purposes' => ['MCU'],
            'frequency' => 'EVERY_VISIT',
            'content' => [...$original->content, 'clauses' => ['Butir baru versi 2.']],
        ];

        $this->asStaff('SUPER_ADMIN')->put('/cms/consent/hiv', $payload)->assertRedirect('/cms/consent');

        $this->assertSame(2, ConsentTemplate::latest('hiv')->version);
        $this->assertSame(['Butir baru versi 2.'], ConsentTemplate::latest('hiv')->content['clauses']);
        // Versi lama tetap tersimpan.
        $this->assertSame(1, $original->fresh()->version);

        // Dokumen khusus perusahaan hanya muncul untuk pasien perusahaan tersebut.
        $this->asStaff('SUPER_ADMIN')->post('/cms/consent', [
            'key' => 'vale-pernyataan',
            'purposes' => ['MCU'],
            'company_ids' => [1],
            'frequency' => 'EVERY_VISIT',
            'content' => ['shortTitle' => 'Surat Pernyataan Owner', 'pageTitle' => 'Surat Pernyataan', 'documentTitle' => 'SURAT PERNYATAAN', 'summary' => 'Pernyataan owner', 'clauses' => ['Isi pernyataan.']],
        ])->assertRedirect('/cms/consent');

        $this->assertContains('vale-pernyataan', ConsentTemplate::activeFor(VisitPurpose::Mcu, 1)->pluck('key')->all());
        $this->assertNotContains('vale-pernyataan', ConsentTemplate::activeFor(VisitPurpose::Mcu, 2)->pluck('key')->all());
    }

    public function test_staff_saves_patient_photo(): void
    {
        $this->asStaff('REGISTRATION')
            ->from('/cms/front-office/pendaftaran?patient=7')
            ->post('/cms/patients/7/foto', ['photo' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBxdWFsaXR5ID0gNTAK/9sAQwAQCwwODAoQDg0OEhEQExgoGhgWFhgxIyUdKDozPTw5Mzg3QEhcTkBEV0U3OFBtUVdfYmdoZz5NcXlwZHhcZWdj/9sAQwEREhIYFRgvGhovY0I4QmNjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2Nj/8AAEQgAAgACAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A8/ooooA//9k='])
            ->assertRedirect('/cms/front-office/pendaftaran?patient=7');

        $this->assertSame('Petugas Uji', PatientPhoto::sole()->taken_by);

        // Isi yang bukan gambar ditolak walau berawalan data:image.
        $this->asStaff('REGISTRATION')
            ->post('/cms/patients/7/foto', ['photo' => 'data:image/jpeg;base64,'.base64_encode('bukan gambar')])
            ->assertSessionHasErrors('photo');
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
                ->where('examination.physical_exam.refleks__kpr.value', null)
                ->where('physical.status', 'WAITING')
                ->where('isLocked', false));

        // Membuka halaman tidak mengubah status; pemeriksaan dimulai lewat tombol "Mulai periksa".
        $this->assertSame(VisitStatus::Waiting, $visit->fresh()->status);

        // Antrean dinamis: sampel lab diambil lebih dulu sebelum ke dokter.
        $this->asStaff('DOCTOR')
            ->post("/cms/poli-mcu/pemeriksaan/{$visit->id}/mulai")
            ->assertSessionHasErrors('start');
        $this->assertStringContainsString('Menunggu pengambilan sampel lab', session('errors')->first('start'));
        $visit->stations()->where('station', McuStation::Laboratory)->update(['status' => StationStatus::Done]);

        $this->asStaff('DOCTOR')->post("/cms/poli-mcu/pemeriksaan/{$visit->id}/mulai")->assertRedirect();
        $this->assertSame(VisitStatus::InProgress, $visit->fresh()->status);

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
        $this->assertSame(StationStatus::Waiting, $stations['RAD']->status);
        $this->assertSame(VisitStatus::InProgress, $visit->fresh()->status);
    }

    public function test_doctor_remeasured_blood_pressure_becomes_the_reference_and_keeps_front_office_value(): void
    {
        $visit = $this->registeredVisit();
        $payload = [
            'ppe_usage' => 'Selalu',
            'work_accident' => 'Tidak',
            'anamnesis' => $this->answers(ExaminationForm::ANAMNESIS),
            'physical_exam' => $this->answers(ExaminationForm::PHYSICAL),
        ];

        $this->asStaff('DOCTOR')->put("/cms/poli-mcu/pemeriksaan/{$visit->id}", [...$payload, 'doctor_systolic' => 130])->assertSessionHasErrors('doctor_diastolic');
        $this->asStaff('DOCTOR')->put("/cms/poli-mcu/pemeriksaan/{$visit->id}", [...$payload, 'doctor_systolic' => 130, 'doctor_diastolic' => 85])->assertSessionHasNoErrors();

        $examination = $visit->examination()->sole();
        $this->assertEquals(130, $examination->systolic);
        $this->assertEquals(85, $examination->diastolic);
        $this->assertEquals(145, $examination->fo_systolic);
        $this->assertSame('Petugas Uji', $examination->bp_rechecked_by);
        // Resume memakai tensi dokter: 145/92 dari FO tidak lagi menjadi temuan.
        $this->assertStringNotContainsString('TD 145', (string) $visit->stations()->where('station', McuStation::Physical)->value('result'));
    }

    public function test_work_accident_details_are_required_when_answered_yes(): void
    {
        $visit = $this->registeredVisit();
        $payload = [
            'ppe_usage' => 'Selalu',
            'work_accident' => 'Ya',
            'anamnesis' => $this->answers(ExaminationForm::ANAMNESIS),
            'physical_exam' => $this->answers(ExaminationForm::PHYSICAL),
        ];

        $this->asStaff('DOCTOR')
            ->put("/cms/poli-mcu/pemeriksaan/{$visit->id}", $payload)
            ->assertSessionHasErrors(['work_accident_details.date', 'work_accident_details.type', 'work_accident_details.body_part', 'work_accident_details.outcome']);

        $this->asStaff('DOCTOR')->put("/cms/poli-mcu/pemeriksaan/{$visit->id}", [...$payload, 'work_accident_details' => [
            'date' => 'Maret 2023', 'place' => '', 'type' => 'Terjepit', 'body_part' => 'Jari tangan kanan', 'outcome' => 'Sembuh total', 'days_off' => '14', 'description' => '',
        ]])->assertSessionHasNoErrors();

        $details = $visit->examination()->sole()->work_accident_details;
        $this->assertSame('Terjepit', $details['type']);
        $this->assertSame(14, $details['days_off']);
        $this->assertNull($details['place']);

        // Dijawab "Tidak": rincian dibuang.
        $this->asStaff('DOCTOR')->put("/cms/poli-mcu/pemeriksaan/{$visit->id}", [...$payload, 'work_accident' => 'Tidak', 'revision_reason' => 'Ternyata bukan kecelakaan kerja'])->assertSessionHasNoErrors();
        $this->assertNull($visit->examination()->sole()->work_accident_details);
    }

    public function test_poli_mcu_examination_after_certificate_is_changed_only_as_a_revision(): void
    {
        $visit = $this->registeredVisit();
        $visit->stations()->update(['status' => StationStatus::Done]);
        $visit->fitToWork()->create(['decision' => FitStatus::Fit, 'decided_at' => now(), 'certificate_number' => 'MCU/KMU/2026/12/0001']);
        $visit->update(['status' => VisitStatus::Done]);

        $this->asStaff('DOCTOR')
            ->get("/cms/poli-mcu/pemeriksaan/{$visit->id}")
            ->assertInertia(fn (Assert $page) => $page->where('isLocked', true)->where('canRevise', true));

        $payload = [
            'ppe_usage' => 'Selalu',
            'work_accident' => 'Tidak',
            'anamnesis' => $this->answers(ExaminationForm::ANAMNESIS),
            'physical_exam' => $this->answers(ExaminationForm::PHYSICAL),
        ];

        // Tanpa alasan ditolak; tombol Mulai periksa tetap tidak bisa dipakai.
        $this->asStaff('DOCTOR')->put("/cms/poli-mcu/pemeriksaan/{$visit->id}", $payload)->assertSessionHasErrors('revision_reason');
        $this->asStaff('DOCTOR')->post("/cms/poli-mcu/pemeriksaan/{$visit->id}/mulai")->assertSessionHasErrors('start');

        $this->asStaff('DOCTOR')
            ->put("/cms/poli-mcu/pemeriksaan/{$visit->id}", [...$payload, 'ppe_usage' => 'Kadang', 'revision_reason' => 'Salah pilih penggunaan APD'])
            ->assertSessionHasNoErrors()
            ->assertRedirect("/cms/poli-mcu/pemeriksaan/{$visit->id}");

        $visit->refresh();
        $this->assertSame('Kadang', $visit->examination->ppe_usage);
        // Status kunjungan & stasiun tetap selesai; resume ditandai perlu ditinjau ulang dan revisi tercatat.
        $this->assertSame(VisitStatus::Done, $visit->status);
        $this->assertSame(StationStatus::Done, $visit->stations()->where('station', McuStation::Physical)->first()->status);
        $this->assertNotNull($visit->review_requested_at);
        $this->assertSame('Salah pilih penggunaan APD', $visit->stationRevisions()->sole()->reason);

        // Riwayat MCU menampilkan peserta yang sudah diperiksa.
        $this->asStaff('DOCTOR')
            ->get('/cms/poli-mcu/riwayat?from='.today()->subDay()->toDateString())
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/poli-mcu/history')
                ->where('visits.items.0.id', $visit->id)
                ->where('visits.items.0.needsReview', true));
    }

    public function test_poli_mcu_start_asks_before_taking_over_another_doctors_patient(): void
    {
        $visit = $this->registeredVisit();
        $visit->stations()->where('station', McuStation::Physical)->update(['status' => StationStatus::InProgress, 'performed_by' => 'dr. Lain']);

        $this->asStaff('DOCTOR')->post("/cms/poli-mcu/pemeriksaan/{$visit->id}/mulai")->assertSessionHasErrors('start');
        $this->assertSame('dr. Lain', $visit->stations()->where('station', McuStation::Physical)->value('performed_by'));

        $this->asStaff('DOCTOR')->post("/cms/poli-mcu/pemeriksaan/{$visit->id}/mulai", ['take_over' => true])->assertRedirect();
        $this->assertSame('Petugas Uji', $visit->stations()->where('station', McuStation::Physical)->value('performed_by'));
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

    public function test_resume_lab_fields_are_filled_per_lab_group(): void
    {
        $visit = $this->registeredVisit();
        $visit->stations()->update(['status' => StationStatus::Done, 'flag' => ResultFlag::Normal, 'result' => 'Normal']);
        $visit->stations()->where('station', McuStation::Laboratory)->update(['measurements' => json_encode(['items' => [
            ['name' => 'Hemoglobin', 'unit' => 'g/dL', 'reference' => '12 - 17', 'category' => 'Hematologi Rutin', 'value' => '18', 'flag' => 'HIGH'],
            ['name' => 'Leukosit', 'unit' => '10^3/uL', 'reference' => '4 - 10', 'value' => '7', 'flag' => 'NORMAL'],
            ['name' => 'SGOT', 'unit' => 'U/L', 'reference' => '< 35', 'category' => 'Kimia', 'value' => '20', 'flag' => 'NORMAL'],
            ['name' => 'HBsAg', 'unit' => null, 'reference' => 'Non reaktif', 'value' => 'Negatif', 'flag' => 'NORMAL'],
            ['name' => 'Amphetamine', 'unit' => null, 'reference' => 'Negatif', 'category' => 'Urinalysis NAPZA', 'value' => 'Negatif', 'flag' => 'NORMAL'],
        ]])]);

        $this->asStaff('DOCTOR')
            ->get("/cms/poli-mcu/resume/{$visit->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('visit.medicalSummary.lab_hematology', 'Hemoglobin 18 g/dL (Tinggi)')
                ->where('visit.medicalSummary.lab_chemistry', 'Dalam batas normal')
                ->where('visit.medicalSummary.lab_immunology', 'Negatif')
                ->where('visit.medicalSummary.lab_napza', 'Negatif')
                ->where('visit.medicalSummary.lab_urine', 'Tidak dilakukan pemeriksaan'));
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
                ->where('visit.suggestion.decision', FitStatus::TemporaryUnfit->value)
                // Resume Medis terisi dari hasil unit; unit di luar paket ditandai tidak dilakukan.
                ->where('visit.medicalSummary.thorax', 'Normal')
                ->where('visit.medicalSummary.lab_hematology', 'THC positif')
                ->where('visit.medicalSummary.ecg', 'Tidak dilakukan pemeriksaan')
                ->where('visit.summaryAttachments', ['xray', 'hematology', 'chemistry', 'urine'])
                ->has('summaryGroups', 4));

        $this->asStaff('DOCTOR')->post("/cms/poli-mcu/resume/{$visit->id}", [
            'decision' => FitStatus::Unfit->value,
            'restrictions' => ['Tidak mengoperasikan alat berat'],
            'notes' => 'Evaluasi lanjutan.',
            'follow_up_poli' => 'Poli Umum',
            'medical_summary' => ['thorax' => ' Kesan normal ', 'advice' => 'Olahraga rutin', 'unknown' => 'x'],
            'summary_attachments' => ['hematology', 'xray'],
        ])->assertRedirect();

        $summary = $visit->fresh()->fitToWork->medical_summary;
        $this->assertSame('Kesan normal', $summary['thorax']);
        $this->assertSame('Olahraga rutin', $summary['advice']);
        $this->assertArrayNotHasKey('unknown', $summary);
        $this->assertSame(['xray', 'hematology'], $summary['attachments']);

        $visit->refresh();
        $this->assertSame(VisitStatus::Done, $visit->status);
        $this->assertSame(FitStatus::Unfit, $visit->fitToWork->decision);
        $this->assertSame(today()->addDays(7)->toDateString(), $visit->fitToWork->follow_up_date->toDateString());
        $this->assertMatchesRegularExpression('#^MCU/KMU/\d{4}/\d{2}/0001$#', $visit->fitToWork->certificate_number);

        $this->asStaff('DOCTOR')->get("/cms/poli-mcu/sertifikat/{$visit->id}")->assertOk();

        // Laporan MCU lengkap: resume, ringkasan, hasil unit, dan semua informed consent yang ditandatangani.
        $visit->consents()->updateOrCreate(['document' => 'mcu'], [
            'consent_template_id' => ConsentTemplate::query()->where('key', 'mcu')->value('id'),
            'template_version' => 1,
            'decision' => 'AGREE',
            'decided_at' => now(),
            'signed_via' => 'FRONT_OFFICE',
        ]);
        $this->asStaff('DOCTOR')
            ->get("/cms/poli-mcu/laporan/{$visit->id}")
            ->assertOk()
            ->assertSee('RESUME MEDIS')
            ->assertSee('Kesan normal')
            ->assertSee('THC positif')
            ->assertSee('PERNYATAAN PERSETUJUAN PEMERIKSAAN KESEHATAN')
            ->assertSee('Kepmen 1827.K.30.MEM.2018');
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

        $this->assertMatchesRegularExpression('#^INV/KMU/'.now()->format('Y/m').'/0001$#', $invoice->number);

        // Tanggal bayar tidak boleh sebelum invoice terbit.
        $this->asStaff('FINANCE')
            ->patch("/cms/front-office/billing/{$invoice->id}/lunas", ['paid_at' => today()->subDay()->toDateString()])
            ->assertSessionHasErrors('paid_at');

        $this->asStaff('FINANCE')->patch("/cms/front-office/billing/{$invoice->id}/lunas", ['paid_at' => today()->toDateString()]);
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);

        // Tandai lunas tidak bisa diulang.
        $this->asStaff('FINANCE')
            ->patch("/cms/front-office/billing/{$invoice->id}/lunas", ['paid_at' => today()->toDateString()])
            ->assertSessionHasErrors('paid_at');
    }

    public function test_bulk_invoice_issue_reports_each_company_and_preview_has_no_number(): void
    {
        $visit = $this->registeredVisit();
        $visit->update(['status' => VisitStatus::Done, 'finished_at' => now()]);
        $period = now()->format('Y-m');

        $this->asStaff('FINANCE')
            ->get("/cms/front-office/billing/pratinjau/1?period={$period}")
            ->assertInertia(fn (Assert $page) => $page->where('invoice.number', null));

        // Perusahaan 99 tidak punya kunjungan: gagal sendiri, perusahaan 1 tetap terbit.
        $this->asStaff('FINANCE')
            ->post('/cms/front-office/billing', ['company_ids' => [1, 99], 'period' => $period])
            ->assertRedirect();

        $this->assertSame(1, CompanyInvoice::count());
        $this->assertSame(1, CompanyInvoice::sole()->company_id);
    }

    public function test_queue_numbers_continue_from_existing_visits_and_never_repeat(): void
    {
        PatientVisit::factory()->create(['purpose' => VisitPurpose::Mcu, 'visit_date' => today(), 'queue_sequence' => 7, 'queue_number' => 'M-007']);

        $first = PatientVisit::factory()->create(['purpose' => VisitPurpose::Mcu, 'visit_date' => today(), 'queue_sequence' => null, 'queue_number' => null]);
        $first->assignQueueNumber();
        $second = PatientVisit::factory()->create(['purpose' => VisitPurpose::Mcu, 'visit_date' => today(), 'queue_sequence' => null, 'queue_number' => null]);
        $second->assignQueueNumber();

        $this->assertSame('M-008', $first->queue_number);
        $this->assertSame('M-009', $second->queue_number);
    }

    public function test_certificate_numbers_compare_as_numbers_not_text(): void
    {
        $visit = PatientVisit::factory()->create();
        $visit->fitToWork()->create(['decision' => FitStatus::Fit, 'decided_at' => now(), 'certificate_number' => 'MCU/KMU/'.now()->format('Y').'/01/0999']);
        $other = PatientVisit::factory()->create();
        $other->fitToWork()->create(['decision' => FitStatus::Fit, 'decided_at' => now(), 'certificate_number' => 'MCU/KMU/'.now()->format('Y').'/02/1000']);

        $this->assertStringEndsWith('/1001', FitToWorkResult::nextCertificateNumber());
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
        $this->assertSame('KW/KMU/'.now()->format('Y/m').'/0001', $visit->receipt_number);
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

        // Mengubah keputusan yang sudah terbit = revisi (wajib alasan); sertifikat lama DICABUT, nomor baru -R1.
        $number = $visit->fitToWork()->value('certificate_number');
        $this->asStaff('DOCTOR')->post("/cms/poli-mcu/resume/{$visit->id}", ['decision' => FitStatus::Fit->value])->assertSessionHasErrors('revision_reason');
        $this->asStaff('DOCTOR')->post("/cms/poli-mcu/resume/{$visit->id}", ['decision' => FitStatus::Fit->value, 'revision_reason' => 'Rujukan tidak diperlukan']);
        $this->assertSame(0, ControlSchedule::count());
        $this->assertSame($number.'-R1', $visit->fitToWork()->value('certificate_number'));
        $this->assertSame($number, $visit->certificateHistories()->value('certificate_number'));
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

    public function test_every_role_can_watch_monitoring_and_nobody_records_results_there(): void
    {
        $station = $this->registeredVisit()->stations->firstWhere('station', McuStation::Laboratory);

        $this->asStaff('REGISTRATION')
            ->get('/cms/poli-mcu/monitoring')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('cms/poli-mcu/monitoring')->where('canRecord', false)->has('visits', 1));

        // Monitoring hanya untuk memantau: hasil stasiun diisi di dasbor unit.
        $this->asStaff('DOCTOR')
            ->patch("/cms/poli-mcu/monitoring/stasiun/{$station->id}", ['status' => 'DONE', 'result' => 'Normal', 'flag' => 'NORMAL'])
            ->assertNotFound();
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
        $today->fitToWork()->create(['decision' => FitStatus::Fit, 'decided_at' => now(), 'certificate_number' => 'SKS-1']);
        $yesterday = PatientVisit::factory()->create(['status' => VisitStatus::Done, 'visit_date' => today()->subDay(), 'queue_sequence' => 1, 'queue_number' => 'A-001']);
        $yesterday->fitToWork()->create(['decision' => FitStatus::Unfit, 'decided_at' => now()->subDay(), 'certificate_number' => 'SKS-2']);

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
            'SUPER_ADMIN' => ['/cms/peta-role', '/cms/sampah-pasien', '/cms/front-office', '/cms/poli-mcu', '/cms/poli-umum'],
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
