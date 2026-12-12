<?php

namespace Tests\Feature;

use App\Models\PatientLoginIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RedirectFallbackTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://meidac-api.test/api/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.meidac.url' => 'https://meidac-api.test']);
    }

    public function test_cms_login_returns_to_the_page_opened_before_login(): void
    {
        $this->fakeCmsLogin('REGISTRATION');

        $this->get('/cms/front-office/antrian')->assertRedirect('/cms/login');

        $this->post('/cms/login', $this->credentials())->assertRedirect('/cms/front-office/antrian');
    }

    public function test_cms_login_ignores_a_page_the_role_cannot_open(): void
    {
        $this->fakeCmsLogin('REGISTRATION');

        $this->get('/cms/poli-mcu/resume')->assertRedirect('/cms/login');

        $this->post('/cms/login', $this->credentials())->assertRedirect('/cms/front-office');
    }

    public function test_cms_login_ignores_a_patient_portal_page(): void
    {
        $this->fakeCmsLogin('DOCTOR');

        $this->get('/profil')->assertRedirect('/login');

        $this->post('/cms/login', $this->credentials())->assertRedirect('/cms/poli-mcu');
    }

    public function test_patient_login_ignores_a_cms_page(): void
    {
        Http::fake([
            self::API.'/auth/patient/login' => Http::response($this->envelope(['token' => 'patient-token', 'patient' => ['id' => 7, 'fullName' => 'Andi']])),
            self::API.'/auth/patient/me' => Http::response($this->envelope(['id' => 7, 'fullName' => 'Andi'])),
        ]);

        $this->get('/cms/patients')->assertRedirect('/cms/login');

        PatientLoginIdentity::remember('andi@example.test', '7324011505900003', '081234567890', 7);

        $this->post('/login', ['identifier' => '7324011505900003', 'password' => 'secret123'])->assertRedirect('/tujuan');
    }

    public function test_form_submitted_after_session_expired_is_not_reopened_after_login(): void
    {
        $this->fakeCmsLogin('REGISTRATION');

        $this->post('/cms/front-office/pendaftaran', [])->assertRedirect('/cms/login');

        $this->post('/cms/login', $this->credentials())->assertRedirect('/cms/front-office');
    }

    public function test_expired_backend_token_returns_to_the_same_page_after_login(): void
    {
        Http::fake([
            self::API.'/cms/patients*' => Http::response(['success' => false, 'message' => 'Token kedaluwarsa.'], 401),
            self::API.'/auth/cms/login' => Http::response($this->envelope(['token' => 'new-token', 'user' => ['id' => 2, 'name' => 'Petugas', 'role' => 'REGISTRATION']])),
        ]);

        $this->withCmsSession('REGISTRATION')
            ->get('/cms/patients?search=andi')
            ->assertRedirect('/cms/login')
            ->assertSessionMissing('meidac.cms');

        $this->post('/cms/login', $this->credentials())->assertRedirect('/cms/patients?search=andi');
    }

    public function test_patient_visit_link_without_a_visit_returns_to_the_visit_page(): void
    {
        $this->withPatientSession()
            ->get('/antrian')
            ->assertRedirect('/tujuan')
            ->assertSessionHas('inertia.flash_data.error');

        $this->withPatientSession()->get('/consent?visitId=999')->assertRedirect('/tujuan');
    }

    public function test_expired_csrf_token_goes_back_instead_of_showing_an_error(): void
    {
        Route::middleware('web')->post('/cms/_csrf-test', fn () => throw new TokenMismatchException);

        $this->from('/cms/front-office/pendaftaran')
            ->post('/cms/_csrf-test')
            ->assertRedirect('/cms/front-office/pendaftaran');

        $this->flushSession();
        $this->flushHeaders();
        $this->post('/cms/_csrf-test')->assertRedirect('/cms');
    }

    public function test_form_errors_without_previous_page_stay_in_the_cms(): void
    {
        $this->withCmsSession()->post('/cms/companies', [])->assertRedirect('/cms')->assertSessionHasErrors('name');

        Http::fake([self::API.'/companies' => Http::response(['success' => false, 'message' => 'Kode sudah dipakai.'], 409)]);

        $this->withCmsSession()
            ->post('/cms/companies', [
                'code' => 'COMP-010',
                'name' => 'PT Sejahtera Medika Utama',
                'address' => 'Jl. Gatot Subroto Kav. 21, Jakarta Selatan',
                'phone' => '0215201234',
                'contactEmail' => 'hrd@sejahtera.example.test',
                'cooperationType' => 'MOU',
                'status' => 'ACTIVE',
            ])
            ->assertRedirect('/cms');
    }

    private function fakeCmsLogin(string $role): void
    {
        Http::fake([self::API.'/auth/cms/login' => Http::response($this->envelope([
            'token' => 'cms-token',
            'user' => ['id' => 2, 'name' => 'Petugas', 'role' => $role],
        ]))]);
    }

    /**
     * @return array{email: string, password: string}
     */
    private function credentials(): array
    {
        return ['email' => 'petugas@example.test', 'password' => 'secret123'];
    }

    private function withCmsSession(string $role = 'SUPER_ADMIN'): self
    {
        return $this->withSession(['meidac.cms' => ['token' => 'cms-token', 'user' => ['id' => 2, 'name' => 'Petugas', 'role' => $role]]]);
    }

    private function withPatientSession(): self
    {
        return $this->withSession(['meidac.patient' => ['token' => 'patient-token', 'user' => ['id' => 7, 'fullName' => 'Andi Pratama']]]);
    }

    /**
     * @return array{success: bool, message: string, data: mixed}
     */
    private function envelope(mixed $data): array
    {
        return ['success' => true, 'message' => 'OK', 'data' => $data];
    }
}
