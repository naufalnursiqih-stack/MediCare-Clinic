<?php

namespace Tests\Feature;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PatientPortalPagesTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://meidac-api.test/api/v1';

    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgo=';

    private const PHOTO = 'data:image/jpeg;base64,/9j/4AAQSkZJRg==';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.meidac.url' => 'https://meidac-api.test']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function publicPages(): array
    {
        return [
            'beranda' => ['/', 'home'],
            'layanan umum' => ['/layanan-umum', 'services/general'],
            'login' => ['/login', 'auth/login'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_public_pages_render_their_component(string $url, string $component): void
    {
        $this->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component));
    }

    public function test_mcu_page_loads_active_packages_as_deferred_prop(): void
    {
        Http::fake([self::API.'/public/mcu-packages*' => Http::response($this->envelope([['id' => 1, 'code' => 'KMU01', 'name' => 'Paket A', 'price' => 1250000]]))]);

        $this->get('/mcu')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('services/mcu')
                ->missing('packages')
                ->loadDeferredProps(fn (Assert $reload) => $reload->where('packages.0.code', 'KMU01')));
    }

    public function test_register_page_loads_mou_companies(): void
    {
        Http::fake([self::API.'/public/companies' => Http::response($this->envelope([['id' => 1, 'code' => 'COMP-001', 'name' => 'PT.A']]))]);

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/register')
                ->loadDeferredProps(fn (Assert $reload) => $reload->where('companies.0.name', 'PT.A')));
    }

    public function test_registration_sends_payload_to_backend_and_returns_verification_link(): void
    {
        Http::fake([self::API.'/patients/register' => Http::response($this->envelope([
            'verificationUrl' => 'https://meidac-api.test/api/v1/auth/patient/verify-email?email=andi%40example.com&token=abcdefghijklmnop',
        ], 'Registrasi berhasil.'), 201)]);

        $this->post('/register', $this->registrationData())
            ->assertRedirect('/register')
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/patients/register'
            && $request['companyId'] === 1
            && $request['companyName'] === null
            && $request['villageName'] === 'LENTENG AGUNG');
    }

    public function test_registration_maps_backend_conflicts_to_form_errors(): void
    {
        Http::fake([self::API.'/patients/register' => Http::response([
            'success' => false,
            'message' => 'NIK sudah terdaftar.',
            'error' => ['code' => 'CONFLICT', 'details' => [['field' => 'nik', 'messages' => ['NIK sudah terdaftar.']]]],
        ], 409)]);

        $this->from('/register')
            ->post('/register', $this->registrationData())
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['nik' => 'NIK sudah terdaftar.']);
    }

    public function test_email_verification_page_shows_backend_result(): void
    {
        Http::fake([self::API.'/auth/patient/verify-email*' => Http::response($this->envelope(null, 'Email berhasil diverifikasi.'))]);

        $this->get('/verify-email?email=andi@example.com&token=abcdefghijklmnop')
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/verify-email')
                ->where('success', true)
                ->where('message', 'Email berhasil diverifikasi.'));
    }

    public function test_patient_login_stores_token_in_session(): void
    {
        Http::fake([
            self::API.'/auth/patient/login' => Http::response($this->envelope([
                'token' => 'patient-token',
                'patient' => ['id' => 7, 'fullName' => 'Andi Pratama'],
            ], 'Login berhasil.')),
            self::API.'/auth/patient/me' => Http::response($this->envelope([
                'email' => 'andi@example.com',
                'patient' => ['id' => 7, 'fullName' => 'Andi Pratama', 'medicalRecordNumber' => 'RM-202611-0001'],
            ])),
        ]);

        $this->post('/login', ['email' => 'andi@example.com', 'password' => 'Rahasia123!'])
            ->assertRedirect('/tujuan')
            ->assertSessionHas('meidac.patient.token', 'patient-token')
            ->assertSessionHas('meidac.patient.user.fullName', 'Andi Pratama')
            ->assertSessionHas('meidac.patient.user.medicalRecordNumber', 'RM-202611-0001');

        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/auth/patient/me'
            && $request->hasHeader('Authorization', 'Bearer patient-token'));
    }

    public function test_failed_patient_login_returns_backend_message(): void
    {
        Http::fake([self::API.'/auth/patient/login' => Http::response([
            'success' => false,
            'message' => 'Email atau password salah.',
            'error' => ['code' => 'UNAUTHORIZED', 'details' => []],
        ], 401)]);

        $this->from('/login')
            ->post('/login', ['email' => 'andi@example.com', 'password' => 'salah'])
            ->assertRedirect('/login')
            ->assertSessionMissing('meidac.patient');
    }

    public function test_visit_flow_requires_login(): void
    {
        $this->get('/tujuan')->assertRedirect('/login');
        $this->get('/antrian?visitId=x')->assertRedirect('/login');
    }

    public function test_starting_a_visit_requires_a_photo_taken_today(): void
    {
        $this->fakePatientProfile();

        $this->withPatientSession()
            ->get('/tujuan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('visit/start')->where('photo', null)->where('photoTakenToday', false));

        $this->withPatientSession()->post('/tujuan')->assertSessionHasErrors('photo');
        $this->assertSame(0, PatientVisit::count());

        PatientPhoto::store(7, self::PHOTO, null);
        $this->travel(1)->day();

        $this->withPatientSession()->get('/tujuan')->assertInertia(fn (Assert $page) => $page->where('photo', self::PHOTO)->where('photoTakenToday', false));
        $this->withPatientSession()->post('/tujuan')->assertSessionHasErrors('photo');
    }

    public function test_patient_without_camera_can_start_a_visit_without_photo(): void
    {
        $this->fakePatientProfile();

        $this->withPatientSession()->post('/tujuan', ['skip_photo' => true])->assertRedirect('/consent?visitId='.PatientVisit::sole()->id);
    }

    public function test_starting_a_visit_creates_an_mcu_visit_after_taking_a_photo(): void
    {
        $this->fakePatientProfile();
        PatientPhoto::store(7, self::PHOTO, null);

        $this->withPatientSession()->get('/tujuan')->assertInertia(fn (Assert $page) => $page->where('photoTakenToday', true));

        $response = $this->withPatientSession()->post('/tujuan');

        $visit = PatientVisit::sole();
        $response->assertRedirect('/consent?visitId='.$visit->id);
        $this->assertSame(7, $visit->patient_id);
        $this->assertSame(VisitPurpose::Mcu, $visit->purpose);
    }

    public function test_open_visit_today_is_continued_instead_of_duplicated(): void
    {
        $this->fakePatientProfile();
        $waitingConsent = PatientVisit::factory()->forPatient(7)->create();

        $this->withPatientSession()->get('/tujuan')->assertRedirect('/consent?visitId='.$waitingConsent->id);
        $this->withPatientSession()->post('/tujuan')->assertRedirect('/consent?visitId='.$waitingConsent->id);
        $this->assertSame(1, PatientVisit::count());

        $waitingConsent->update(['status' => VisitStatus::WaitingRegistration]);
        $this->withPatientSession()->get('/tujuan')->assertRedirect('/antrian?visitId='.$waitingConsent->id);
    }

    public function test_patient_takes_camera_photo_before_choosing_visit_purpose(): void
    {
        $this->fakePatientProfile();

        $this->withPatientSession()->post('/tujuan/foto', ['photo' => 'not-an-image'])->assertSessionHasErrors('photo');

        $this->withPatientSession()
            ->post('/tujuan/foto', ['photo' => self::PHOTO])
            ->assertRedirect('/tujuan');

        $this->assertSame(self::PHOTO, PatientPhoto::urlFor(7));
        $this->assertTrue(PatientPhoto::takenTodayFor(7));
        $this->withPatientSession()->post('/profil/foto', ['photo' => self::PHOTO])->assertNotFound();
    }

    public function test_consent_page_shows_patient_profile_for_the_letter(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create();

        $this->withPatientSession()
            ->get('/consent?visitId='.$visit->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('consent/index')
                ->where('visitId', $visit->id)
                ->where('patient.fullName', 'Andi Pratama'));
    }

    public function test_patient_cannot_open_another_patients_visit(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(99)->create();

        $this->withPatientSession()->get('/consent?visitId='.$visit->id)->assertForbidden();
    }

    public function test_walk_in_visit_from_front_office_skips_portal_consent(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create([
            'source' => PatientVisit::SOURCE_FRONT_OFFICE,
            'status' => VisitStatus::InProgress,
            'queue_number' => 'M-004',
        ]);

        $this->withPatientSession()->get('/tujuan')->assertRedirect('/antrian?visitId='.$visit->id);
        $this->withPatientSession()->get('/consent?visitId='.$visit->id)->assertRedirect('/antrian?visitId='.$visit->id);
        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('queue')->where('queueNumber', 'M-004')->where('status', 'IN_PROGRESS'));

        $this->withPatientSession()
            ->post('/consent', [
                'visitId' => $visit->id,
                'decisions' => ['mcu' => 'AGREE', 'hiv' => 'AGREE', 'narkoba' => 'AGREE'],
                'signature' => self::SIGNATURE,
            ])
            ->assertRedirect('/antrian?visitId='.$visit->id);

        $this->assertSame(VisitStatus::InProgress, $visit->refresh()->status);
    }

    public function test_queue_page_shows_mcu_journey_steps_from_stations(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create([
            'source' => PatientVisit::SOURCE_FRONT_OFFICE,
            'status' => VisitStatus::InProgress,
            'queue_number' => 'M-002',
        ]);
        $visit->stations()->createMany([
            ['station' => McuStation::Physical, 'sequence' => 1, 'status' => StationStatus::Done],
            ['station' => McuStation::Laboratory, 'sequence' => 2, 'status' => StationStatus::InProgress],
            ['station' => McuStation::Spirometry, 'sequence' => 3, 'status' => StationStatus::Waiting],
        ]);

        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page
                ->component('queue')
                ->missing('measurements')
                ->has('steps', 6)
                ->where('steps.0.key', 'registration')
                ->where('steps.0.state', 'done')
                ->where('steps.1.state', 'done')
                ->where('steps.2.label', 'Pemeriksaan Fisik')
                ->where('steps.2.state', 'done')
                ->where('steps.3.label', 'Laboratorium')
                ->where('steps.3.state', 'current')
                ->where('steps.4.state', 'upcoming')
                ->where('steps.5.key', 'resume')
                ->where('steps.5.state', 'upcoming'));
    }

    public function test_queue_page_marks_registration_as_current_step_before_front_office_verifies(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create([
            'purpose' => VisitPurpose::General,
            'status' => VisitStatus::WaitingRegistration,
        ]);

        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page
                ->component('queue')
                ->where('steps.0.state', 'current')
                ->where('steps.2.key', 'doctor')
                ->where('steps.2.state', 'upcoming')
                ->where('steps.3.key', 'payment'));
    }

    public function test_saving_consents_assigns_a_queue_number_per_service(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create(['purpose' => 'MCU']);

        $this->withPatientSession()
            ->post('/consent', [
                'visitId' => $visit->id,
                'decisions' => ['mcu' => 'AGREE', 'hiv' => 'DISAGREE', 'narkoba' => 'AGREE'],
                'signature' => self::SIGNATURE,
            ])
            ->assertRedirect('/antrian?visitId='.$visit->id);

        $visit->refresh();
        $this->assertSame('M-001', $visit->queue_number);
        $this->assertSame(VisitStatus::WaitingRegistration, $visit->status);
        $this->assertSame('DISAGREE', $visit->consents()->where('document', 'hiv')->value('decision'));

        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page->component('queue')->where('queueNumber', 'M-001'));
    }

    public function test_queue_page_marks_vitals_step_done_once_front_office_measures_it(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create([
            'status' => VisitStatus::WaitingRegistration,
            'consented_at' => now(),
            'queue_number' => 'M-001',
        ]);

        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page->where('steps.1.key', 'vitals')->where('steps.1.state', 'upcoming'));

        $visit->examination()->create(['height_cm' => 168, 'weight_kg' => 65, 'systolic' => 118, 'diastolic' => 76, 'measured_at' => now()]);

        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('steps.1.state', 'done')
                ->reloadOnly(['steps', 'status'], fn (Assert $reload) => $reload
                    ->where('steps.1.state', 'done')
                    ->missing('visitId')));
    }

    public function test_all_consent_decisions_are_required(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create();

        $this->withPatientSession()
            ->post('/consent', ['visitId' => $visit->id, 'decisions' => ['mcu' => 'AGREE'], 'signature' => self::SIGNATURE])
            ->assertSessionHasErrors(['decisions.hiv', 'decisions.narkoba']);
    }

    public function test_expired_token_logs_the_patient_out(): void
    {
        Http::fake([self::API.'/patients/me' => Http::response([
            'success' => false,
            'message' => 'Belum login atau sesi tidak valid.',
            'error' => ['code' => 'UNAUTHORIZED', 'details' => []],
        ], 401)]);

        $this->withPatientSession()
            ->get('/profil')
            ->assertRedirect('/login')
            ->assertSessionMissing('meidac.patient');
    }

    public function test_profile_visit_history_keeps_the_local_visit_date(): void
    {
        $this->travelTo(now()->setTimezone('Asia/Makassar')->setTime(7, 30));
        Http::fake([self::API.'/patients/me' => Http::response($this->envelope(['id' => 7, 'fullName' => 'Andi Pratama']))]);
        PatientVisit::factory()->forPatient(7)->create(['visit_date' => today()]);

        $this->withPatientSession()
            ->get('/profil')
            ->assertInertia(fn (Assert $page) => $page->where('visits.0.visit_date', today()->toDateString()));
    }

    public function test_profile_update_is_sent_to_backend(): void
    {
        Http::fake([self::API.'/patients/me' => Http::response($this->envelope(['id' => 7, 'fullName' => 'Andi P.']))]);

        $this->withPatientSession()
            ->patch('/profil', [
                'fullName' => 'Andi P.',
                'phone' => '081234567890',
                'address' => 'Jl. Melati No. 15',
                'companySelection' => 'Lainnya',
                'companyNameOther' => 'CV Maju',
                'position' => 'Staff',
            ])
            ->assertRedirect('/profil');

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && $request['companyId'] === null
            && $request['companyName'] === 'CV Maju'
            && $request->hasHeader('Authorization', 'Bearer patient-token'));
    }

    private function withPatientSession(): self
    {
        return $this->withSession(['meidac.patient' => ['token' => 'patient-token', 'user' => ['id' => 7, 'fullName' => 'Andi Pratama']]]);
    }

    private function fakePatientProfile(): void
    {
        Http::fake([self::API.'/patients/me' => Http::response($this->envelope([
            'id' => 7,
            'fullName' => 'Andi Pratama',
            'nik' => '3171012005950001',
            'medicalRecordNumber' => 'RM-202611-0001',
        ]))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function envelope(mixed $data, string $message = 'OK'): array
    {
        return ['success' => true, 'message' => $message, 'data' => $data];
    }

    /**
     * @return array<string, string>
     */
    private function registrationData(): array
    {
        return [
            'fullName' => 'Andi Pratama',
            'nik' => '3171012005950001',
            'birthPlace' => 'Jakarta',
            'birthDate' => '1995-05-20',
            'gender' => 'L',
            'nationality' => 'Indonesia',
            'address' => 'Jl. Melati No. 15 RT 02/RW 04',
            'provinceId' => '31',
            'provinceName' => 'DKI JAKARTA',
            'regencyId' => '3171',
            'regencyName' => 'KOTA ADM. JAKARTA SELATAN',
            'districtId' => '317101',
            'districtName' => 'JAGAKARSA',
            'villageId' => '3171011001',
            'villageName' => 'LENTENG AGUNG',
            'phone' => '081234567890',
            'email' => 'andi@example.com',
            'companySelection' => '1',
            'companyNameOther' => '',
            'position' => 'Supervisor',
            'password' => 'Rahasia123!',
            'confirmPassword' => 'Rahasia123!',
        ];
    }
}
