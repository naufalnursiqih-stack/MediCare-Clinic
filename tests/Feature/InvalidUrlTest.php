<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Alamat dengan ID atau tanggal yang salah format menampilkan halaman 404 / kembali ke halaman yang aman,
 * bukan error server (500).
 */
class InvalidUrlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.meidac.url' => 'https://meidac-api.test']);
        Http::fake();
    }

    public function test_non_numeric_ids_show_not_found(): void
    {
        foreach (['/cms/patients/abc', '/cms/companies/abc', '/cms/mcu-packages/abc', '/cms/front-office/billing/pratinjau/abc'] as $url) {
            $this->asStaff('SUPER_ADMIN')->get($url)->assertNotFound();
        }

        Http::assertNothingSent();
    }

    public function test_malformed_visit_id_shows_not_found_in_cms(): void
    {
        $this->asStaff('REGISTRATION')->get('/cms/kunjungan/abc/slip')->assertNotFound();
        $this->asStaff('DOCTOR')->get('/cms/poli-mcu/pemeriksaan/123')->assertNotFound();
    }

    public function test_invalid_queue_date_falls_back_to_today(): void
    {
        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/antrian?date=xyz')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('date', today()->toDateString()));
    }

    public function test_malformed_visit_id_in_patient_portal_returns_to_visit_page(): void
    {
        $this->withSession(['meidac.patient' => [
            'token' => 'patient-token',
            'user' => ['id' => 7, 'fullName' => 'Andi Pratama'],
            'profile' => ['data' => ['id' => 7, 'fullName' => 'Andi Pratama'], 'expiresAt' => now()->addMinutes(5)->getTimestamp()],
        ]])
            ->get('/antrian?visitId=123')
            ->assertRedirect('/tujuan');
    }

    private function asStaff(string $role): self
    {
        return $this->withSession(['meidac.cms' => ['token' => 'cms-token', 'user' => ['id' => 2, 'name' => 'Petugas Uji', 'role' => $role]]]);
    }
}
