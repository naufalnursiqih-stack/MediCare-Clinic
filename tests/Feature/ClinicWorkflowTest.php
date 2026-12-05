<?php

namespace Tests\Feature;

use App\Enums\FitStatus;
use App\Enums\InvoiceStatus;
use App\Enums\McuStation;
use App\Enums\ResultFlag;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\CompanyInvoice;
use App\Models\McuBatch;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Models\VisitStation;
use App\Services\Mcu\ExaminationForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            [McuStation::Physical, McuStation::Laboratory, McuStation::Narcotics, McuStation::Radiology],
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
        $this->assertCount(4, $visit->stations);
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
        $this->assertSame(ResultFlag::Attention, $stations['FIS']->flag);
        $this->assertStringContainsString('Paru · Ronki: Ada (Kanan) – basah', (string) $stations['FIS']->result);
        $this->assertStringContainsString('TD 145/92', (string) $stations['FIS']->result);
        $this->assertSame(StationStatus::InProgress, $stations['LAB']->status);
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

    public function test_resume_suggests_decision_and_issues_certificate(): void
    {
        $visit = $this->registeredVisit();
        $visit->stations()->update(['status' => StationStatus::Done, 'flag' => ResultFlag::Normal, 'result' => 'Normal']);
        $visit->stations()->where('station', McuStation::Narcotics)->update(['flag' => ResultFlag::Critical, 'result' => 'THC positif']);

        $this->asStaff('DOCTOR')
            ->get("/cms/poli-mcu/resume/{$visit->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/poli-mcu/resume')
                ->where('visit.suggestion.decision', FitStatus::Unfit->value));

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

    public function test_front_office_and_poli_mcu_pages_render(): void
    {
        $this->registeredVisit();

        foreach (['/cms/front-office', '/cms/front-office/antrian', '/cms/front-office/rombongan', '/cms/front-office/billing'] as $url) {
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
