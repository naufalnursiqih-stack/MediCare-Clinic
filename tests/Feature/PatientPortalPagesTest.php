<?php

namespace Tests\Feature;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\McuBatch;
use App\Models\PatientLoginIdentity;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Models\TrashedPatient;
use App\Support\ArrivalCode;
use App\Support\NewPatientsToday;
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

    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=';

    private const PHOTO = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBxdWFsaXR5ID0gNTAK/9sAQwAQCwwODAoQDg0OEhEQExgoGhgWFhgxIyUdKDozPTw5Mzg3QEhcTkBEV0U3OFBtUVdfYmdoZz5NcXlwZHhcZWdj/9sAQwEREhIYFRgvGhovY0I4QmNjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2Nj/8AAEQgAAgACAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A8/ooooA//9k=';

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

        // Setelah mendaftar, pasien bisa masuk dengan NIK atau No. HP.
        $this->assertSame(['andi@example.com'], PatientLoginIdentity::emailsFor($this->registrationData()['nik']));
        $this->assertSame(['andi@example.com'], PatientLoginIdentity::emailsFor('081234567890'));
    }

    public function test_patient_registered_through_register_appears_in_front_office_registration(): void
    {
        Http::fake([
            self::API.'/patients/register' => Http::response($this->envelope(['patient' => ['id' => 7, 'medicalRecordNumber' => 'RM-202612-0007']], 'Registrasi berhasil.'), 201),
            self::API.'/public/companies' => Http::response($this->envelope([['id' => 1, 'name' => 'PT.A']])),
        ]);

        $this->post('/register', $this->registrationData())->assertRedirect('/register');

        // Tampil di Pendaftaran FO sampai kunjungannya didaftarkan.
        $this->assertSame('RM-202612-0007', NewPatientsToday::pending()[0]['medicalRecordNumber']);
        PatientVisit::factory()->forPatient(7)->create(['visit_date' => today()]);
        $this->assertSame([], NewPatientsToday::pending());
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
            ->assertSessionHasErrors(['nik' => 'NIK ini sudah terdaftar di klinik.', 'form']);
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

        PatientLoginIdentity::remember('andi@example.com', '3171012005950001', '0812-3456-7890', 7);

        $this->post('/login', ['identifier' => '3171012005950001', 'password' => 'Rahasia123!'])
            ->assertRedirect('/tujuan')
            ->assertSessionHas('meidac.patient.token', 'patient-token')
            ->assertSessionHas('meidac.patient.user.fullName', 'Andi Pratama')
            ->assertSessionHas('meidac.patient.user.medicalRecordNumber', 'RM-202611-0001');

        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/auth/patient/me'
            && $request->hasHeader('Authorization', 'Bearer patient-token'));
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/auth/patient/login'
            && $request['email'] === 'andi@example.com');
    }

    public function test_patient_logs_in_with_phone_number_in_any_format(): void
    {
        PatientLoginIdentity::remember('andi@example.com', '3171012005950001', '0812-3456-7890', 7);
        Http::fake([
            self::API.'/auth/patient/login' => Http::response($this->envelope(['token' => 'patient-token', 'patient' => ['id' => 7, 'fullName' => 'Andi Pratama']])),
            self::API.'/auth/patient/me' => Http::response($this->envelope(['id' => 7, 'fullName' => 'Andi Pratama'])),
        ]);

        $this->post('/login', ['identifier' => '+62 812 3456 7890', 'password' => 'Rahasia123!'])
            ->assertRedirect('/tujuan')
            ->assertSessionHas('meidac.patient.token', 'patient-token');
    }

    public function test_shared_phone_number_logs_in_to_the_account_whose_password_matches(): void
    {
        PatientLoginIdentity::remember('ayah@example.com', '3171012005950001', '081234567890', 7);
        PatientLoginIdentity::remember('anak@example.com', '3171012005950002', '081234567890', 8);
        Http::fake([
            self::API.'/auth/patient/login' => fn (Request $request) => $request['email'] === 'anak@example.com'
                ? Http::response($this->envelope(['token' => 'anak-token', 'patient' => ['id' => 8, 'fullName' => 'Anak']]))
                : Http::response(['success' => false, 'message' => 'Email atau password salah.', 'error' => ['code' => 'UNAUTHORIZED', 'details' => []]], 401),
            self::API.'/auth/patient/me' => Http::response($this->envelope(['id' => 8, 'fullName' => 'Anak'])),
        ]);

        $this->post('/login', ['identifier' => '081234567890', 'password' => 'Rahasia123!'])
            ->assertRedirect('/tujuan')
            ->assertSessionHas('meidac.patient.token', 'anak-token');
    }

    public function test_unknown_nik_or_phone_is_rejected_without_calling_the_backend(): void
    {
        Http::fake();

        $this->from('/login')->post('/login', ['identifier' => '3171012005950009', 'password' => 'Rahasia123!'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('identifier');

        Http::assertNothingSent();
    }

    public function test_registration_and_cms_edits_keep_the_login_lookup_current(): void
    {
        PatientLoginIdentity::remember('andi@example.com', '3171012005950001', '081234567890', 7);

        PatientLoginIdentity::remember(null, '3171012005950001', '0821-9999-0000', 7);
        PatientLoginIdentity::rememberPatient(['id' => 9, 'nik' => '3171012005950003', 'phone' => '+6285200001111', 'account' => ['email' => 'Budi@Example.com']]);

        $this->assertSame(['andi@example.com'], PatientLoginIdentity::emailsFor('082199990000'));
        $this->assertSame([], PatientLoginIdentity::emailsFor('081234567890'));
        $this->assertSame(['budi@example.com'], PatientLoginIdentity::emailsFor('085200001111'));
        $this->assertSame(['budi@example.com'], PatientLoginIdentity::emailsFor('3171012005950003'));
    }

    public function test_deleted_patient_cannot_log_in_or_stay_logged_in(): void
    {
        TrashedPatient::query()->create(['patient_id' => 7, 'name' => 'Andi Pratama', 'reason' => 'Data uji', 'purged_at' => now()]);
        Http::fake([
            self::API.'/auth/patient/login' => Http::response($this->envelope(['token' => 'patient-token', 'patient' => ['id' => 7]])),
            self::API.'/patients/me' => Http::response($this->envelope(['id' => 7, 'fullName' => '[DIHAPUS] Andi Pratama'])),
            self::API.'/auth/patient/logout' => Http::response($this->envelope(null)),
        ]);

        PatientLoginIdentity::remember('andi@example.com', '3171012005950001', '081234567890', 7);

        $this->from('/login')->post('/login', ['identifier' => '3171012005950001', 'password' => 'Rahasia123!'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('identifier')
            ->assertSessionMissing('meidac.patient.token');

        // Sesi yang terlanjur aktif diakhiri saat membuka halaman portal.
        $this->withPatientSession()->get('/tujuan')->assertRedirect('/login');
    }

    public function test_failed_patient_login_returns_backend_message(): void
    {
        Http::fake([self::API.'/auth/patient/login' => Http::response([
            'success' => false,
            'message' => 'Email atau password salah.',
            'error' => ['code' => 'UNAUTHORIZED', 'details' => []],
        ], 401)]);

        PatientLoginIdentity::remember('andi@example.com', '3171012005950001', '081234567890', 7);

        $this->from('/login')
            ->post('/login', ['identifier' => '3171012005950001', 'password' => 'salah'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('identifier')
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
                'agreements' => ['mcu' => true, 'hiv' => true, 'narkoba' => true, 'pelepasan' => true],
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
                // Tanda vital + stasiun paket; resume & bacaan dokter tidak ditampilkan ke pasien.
                ->has('steps', 4)
                ->where('steps.0.key', 'vitals')
                ->where('steps.0.state', 'done')
                ->where('steps.1.label', 'Dokter Umum')
                ->where('steps.1.state', 'done')
                ->where('steps.2.label', 'Pengambilan sampel')
                ->where('steps.2.state', 'current')
                ->where('steps.3.label', 'Spirometri')
                ->where('steps.3.state', 'upcoming')
                ->where('finished', false));

        // Semua stasiun dijalani (lab menunggu hasil dihitung selesai): antrean diganti tampilan selesai.
        $visit->stations()->where('station', McuStation::Laboratory)->update(['status' => StationStatus::SampleTaken]);
        $visit->stations()->where('station', McuStation::Spirometry)->update(['status' => StationStatus::AwaitingReading]);
        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page->where('finished', true));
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
                ->where('steps.0.key', 'vitals')
                ->where('steps.0.state', 'current')
                ->where('steps.1.key', 'doctor')
                ->where('steps.1.state', 'upcoming')
                ->where('steps.2.key', 'payment'));
    }

    public function test_queue_number_is_given_on_arrival_after_consent(): void
    {
        $this->fakePatientProfile();
        // QR kedatangan hanya untuk peserta MCU rombongan yang dijadwalkan hari ini.
        $visit = PatientVisit::factory()->forPatient(7)->create(['purpose' => 'MCU', 'nik' => '3171012005950001']);
        McuBatch::query()->create(['code' => 'RMB-001', 'company_id' => 1, 'company_name' => 'PT.A', 'scheduled_date' => today(), 'mcu_type' => 'ANNUAL'])
            ->participants()->create(['nik' => '3171012005950001', 'full_name' => 'ANDI', 'gender' => 'L']);

        $this->withPatientSession()
            ->post('/consent', [
                'visitId' => $visit->id,
                'agreements' => ['mcu' => true, 'hiv' => true, 'narkoba' => true, 'pelepasan' => true],
                'signature' => self::SIGNATURE,
            ])
            ->assertRedirect('/antrian?visitId='.$visit->id);

        $visit->refresh();
        $this->assertNull($visit->queue_number);
        $this->assertSame(VisitStatus::WaitingRegistration, $visit->status);
        $this->assertSame('AGREE', $visit->consents()->where('document', 'hiv')->value('decision'));
        // Persetujuan merujuk versi dokumen yang ditandatangani.
        $this->assertSame(1, $visit->consents()->where('document', 'hiv')->value('template_version'));
        $this->assertSame('SIGNED', $visit->consentLogs()->value('action'));

        // Belum memindai QR: tombol "Saya sudah tiba" belum muncul dan POST ditolak.
        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page->component('queue')
                ->where('queueNumber', null)
                ->where('arrival.needed', true)
                ->where('arrival.scanned', false));
        $this->withPatientSession()->post('/tiba', ['visitId' => $visit->id]);
        $this->assertNull($visit->refresh()->queue_number);

        // QR hari lain / palsu ditolak.
        $this->withPatientSession()->get('/tiba?kode=salah')->assertRedirect('/tujuan');
        $this->withPatientSession()->get('/tiba?kode='.ArrivalCode::for(today()->subDay()))->assertRedirect('/tujuan');

        $this->withPatientSession()->get('/tiba?kode='.ArrivalCode::for())->assertRedirect('/antrian?visitId='.$visit->id);
        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page->where('arrival.scanned', true));

        $this->withPatientSession()->post('/tiba', ['visitId' => $visit->id])->assertRedirect('/antrian?visitId='.$visit->id);
        $visit->refresh();
        $this->assertSame('M-001', $visit->queue_number);
        $this->assertNotNull($visit->arrived_at);

        // Menekan lagi tidak mengubah nomor.
        $this->withPatientSession()->post('/tiba', ['visitId' => $visit->id]);
        $this->assertSame('M-001', $visit->refresh()->queue_number);

        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page->component('queue')->where('queueNumber', 'M-001')->where('arrival.needed', false));
    }

    public function test_patient_sees_a_call_banner_when_a_unit_calls_them(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create(['status' => VisitStatus::Waiting, 'queue_sequence' => 1, 'queue_number' => 'M-001']);
        $visit->stations()->create(['station' => McuStation::Laboratory, 'sequence' => 1, 'status' => StationStatus::Called, 'called_at' => now()]);

        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page->where('call.unit', McuStation::Laboratory->label()));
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
            ->assertInertia(fn (Assert $page) => $page->where('steps.0.key', 'vitals')->where('steps.0.state', 'current'));

        $visit->examination()->create(['height_cm' => 168, 'weight_kg' => 65, 'systolic' => 118, 'diastolic' => 76, 'measured_at' => now()]);

        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('steps.0.state', 'done')
                ->reloadOnly(['steps', 'status'], fn (Assert $reload) => $reload
                    ->where('steps.0.state', 'done')
                    ->missing('visitId')));
    }

    public function test_individual_portal_patient_gets_a_queue_number_right_after_consent(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create(['purpose' => 'MCU', 'nik' => '3171012005950001']);

        $this->withPatientSession()
            ->post('/consent', [
                'visitId' => $visit->id,
                'agreements' => ['mcu' => true, 'hiv' => true, 'narkoba' => true, 'pelepasan' => true],
                'signature' => self::SIGNATURE,
            ])
            ->assertRedirect('/antrian?visitId='.$visit->id);

        $visit->refresh();
        $this->assertSame('M-001', $visit->queue_number);
        $this->assertNotNull($visit->arrived_at);
        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page->where('queueNumber', 'M-001')->where('arrival.needed', false)
                // Paket belum dipilih FO: satu baris penanda stasiun sebelum Resume.
                ->where('steps.1.key', 'stations')->has('steps', 2));
    }

    public function test_every_mcu_consent_must_be_agreed(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create();

        $this->withPatientSession()
            ->post('/consent', ['visitId' => $visit->id, 'agreements' => ['mcu' => true, 'hiv' => false, 'pelepasan' => true], 'signature' => self::SIGNATURE])
            ->assertSessionHasErrors(['agreements.hiv', 'agreements.narkoba']);

        $this->assertNull($visit->fresh()->queue_number);
    }

    public function test_patient_with_questions_goes_to_front_office_without_a_queue_number(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create();

        $this->withPatientSession()
            ->post('/consent/tanya', ['visitId' => $visit->id, 'note' => 'Tanya soal tes HIV'])
            ->assertRedirect('/antrian?visitId='.$visit->id);

        $visit->refresh();
        $this->assertSame(VisitStatus::ConsentQuestion, $visit->status);
        $this->assertNull($visit->queue_number);
        $this->assertSame('Tanya soal tes HIV', $visit->consentLogs()->value('note'));

        $this->withPatientSession()
            ->get('/antrian?visitId='.$visit->id)
            ->assertInertia(fn (Assert $page) => $page->component('queue')->where('status', 'CONSENT_QUESTION'));
    }

    public function test_patient_can_cancel_before_front_office_submits(): void
    {
        $this->fakePatientProfile();
        $visit = PatientVisit::factory()->forPatient(7)->create(['status' => VisitStatus::WaitingRegistration, 'consented_at' => now()]);

        $this->withPatientSession()->post('/kunjungan/batal', ['visitId' => $visit->id])->assertRedirect('/tujuan');
        $this->assertSame(VisitStatus::Cancelled, $visit->fresh()->status);

        // Kunjungan yang sudah disubmit FO tidak bisa dibatalkan pasien.
        $submitted = PatientVisit::factory()->forPatient(7)->create(['status' => VisitStatus::Waiting, 'queue_number' => 'M-002']);
        $this->withPatientSession()->post('/kunjungan/batal', ['visitId' => $submitted->id])->assertSessionHasErrors('visit');
        $this->assertSame(VisitStatus::Waiting, $submitted->fresh()->status);
    }

    public function test_unsubmitted_portal_visits_expire_after_midnight(): void
    {
        $this->fakePatientProfile();
        $yesterday = PatientVisit::factory()->forPatient(7)->create(['visit_date' => today()->subDay(), 'status' => VisitStatus::WaitingRegistration]);
        $today = PatientVisit::factory()->forPatient(7)->create(['status' => VisitStatus::WaitingConsent]);

        $this->artisan('kunjungan:kedaluwarsa')->assertSuccessful();

        $this->assertSame(VisitStatus::Expired, $yesterday->fresh()->status);
        $this->assertSame(VisitStatus::WaitingConsent, $today->fresh()->status);

        // Halaman tujuan memberi tahu kunjungan yang kedaluwarsa (kunjungan hari ini tetap dilanjutkan).
        $today->update(['status' => VisitStatus::Cancelled]);
        $this->withPatientSession()
            ->get('/tujuan')
            ->assertInertia(fn (Assert $page) => $page->component('visit/start')->where('expiredVisit.purpose', 'MCU'));
    }

    public function test_cron_endpoint_requires_the_secret(): void
    {
        config(['services.cron_secret' => 'rahasia']);
        PatientVisit::factory()->forPatient(7)->create(['visit_date' => today()->subDay(), 'status' => VisitStatus::WaitingConsent]);

        $this->get('/cron/kunjungan-kedaluwarsa')->assertForbidden();
        $this->withHeader('Authorization', 'Bearer rahasia')->get('/cron/kunjungan-kedaluwarsa')->assertOk()->assertJson(['expired' => 1]);
    }

    public function test_patient_can_open_a_second_visit_with_another_purpose(): void
    {
        $this->fakePatientProfile();
        $mcu = PatientVisit::factory()->forPatient(7)->create(['status' => VisitStatus::InProgress, 'queue_number' => 'M-001']);

        $this->withPatientSession()->get('/tujuan')->assertRedirect('/antrian?visitId='.$mcu->id);
        $this->withPatientSession()->get('/tujuan?baru=1')->assertOk();

        $this->withPatientSession()->post('/tujuan', ['purpose' => 'GENERAL', 'skip_photo' => true]);

        $this->assertSame(2, PatientVisit::count());
        $this->assertSame(1, PatientVisit::query()->where('purpose', VisitPurpose::General)->count());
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
