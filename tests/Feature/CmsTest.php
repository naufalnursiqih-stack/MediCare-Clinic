<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CmsTest extends TestCase
{
    private const API = 'https://meidac-api.test/api/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.meidac.url' => 'https://meidac-api.test']);
    }

    public function test_cms_pages_require_login(): void
    {
        $this->get('/cms')->assertRedirect('/cms/login');
        $this->get('/cms/patients')->assertRedirect('/cms/login');
    }

    public function test_each_role_is_sent_to_its_own_home(): void
    {
        $this->withCmsSession('REGISTRATION')->get('/cms')->assertRedirect('/cms/front-office');
        $this->withCmsSession('DOCTOR')->get('/cms')->assertRedirect('/cms/poli-mcu');
    }

    public function test_roles_cannot_open_other_areas(): void
    {
        $this->withCmsSession('REGISTRATION')->get('/cms/poli-mcu')->assertForbidden();
        $this->withCmsSession('DOCTOR')->get('/cms/front-office')->assertForbidden();
        $this->withCmsSession('REGISTRATION')->get('/cms/companies')->assertForbidden();
        $this->withCmsSession('UNKNOWN_ROLE')->get('/cms')->assertForbidden();
    }

    public function test_cms_login_stores_token_and_user(): void
    {
        Http::fake([self::API.'/auth/cms/login' => Http::response($this->envelope([
            'token' => 'cms-token',
            'user' => ['id' => 2, 'name' => 'Petugas Registrasi', 'role' => 'REGISTRATION'],
        ]))]);

        $this->post('/cms/login', ['email' => 'petugas@example.test', 'password' => 'secret123'])
            ->assertRedirect('/cms/front-office')
            ->assertSessionHas('meidac.cms.token', 'cms-token')
            ->assertSessionHas('meidac.cms.user.role', 'REGISTRATION');
    }

    public function test_dashboard_refreshes_user_and_loads_stats(): void
    {
        Http::fake([
            self::API.'/auth/cms/me' => Http::response($this->envelope(['id' => 2, 'name' => 'Petugas', 'role' => 'SUPER_ADMIN'])),
            self::API.'/health' => Http::response($this->envelope(['service' => 'MEIDAC Backend API', 'database' => 'connected'])),
            self::API.'/cms/patients*' => Http::response($this->paginated([], 42)),
            self::API.'/companies*' => Http::response($this->paginated([], 3)),
            self::API.'/mcu-packages*' => Http::response($this->paginated([], 2)),
            self::API.'/examinations*' => Http::response($this->paginated([], 127)),
        ]);

        $this->withCmsSession()
            ->get('/cms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/dashboard')
                ->where('user.name', 'Petugas')
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('stats.patients', 42)
                    ->where('stats.examinations', 127)
                    ->where('health.database', 'connected')));
    }

    public function test_patient_list_passes_filters_to_backend(): void
    {
        Http::fake([self::API.'/cms/patients*' => Http::response($this->paginated([['id' => 1, 'fullName' => 'Andi', 'nik' => '3171012005950001']], 1))]);

        $this->withCmsSession()
            ->get('/cms/patients?search=andi&companyId=1')
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/patients/index')
                ->where('patients.items.0.fullName', 'Andi')
                ->where('patients.meta.total', 1)
                ->where('filters.search', 'andi'));

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), self::API.'/cms/patients')
            && $request['search'] === 'andi'
            && $request->hasHeader('Authorization', 'Bearer cms-token'));
    }

    public function test_examination_tree_is_normalized_for_package_form(): void
    {
        Http::fake([self::API.'/examinations/grouped*' => Http::response($this->envelope([
            [
                'id' => 1,
                'name' => 'LABORATORIUM',
                'categories' => [
                    ['id' => 2, 'name' => 'Hematologi Rutin', 'examinations' => [['id' => 10, 'name' => 'Leukosit', 'checked' => true]]],
                ],
            ],
        ]))]);

        $this->withCmsSession()
            ->get('/cms/mcu-packages/create')
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/mcu-packages/form')
                ->where('tree.0.name', 'LABORATORIUM')
                ->where('tree.0.categories.0.items.0.name', 'Leukosit')
                ->where('tree.0.categories.0.items.0.checked', true));
    }

    public function test_checklist_falls_back_to_examination_list_when_grouped_endpoint_fails(): void
    {
        Http::fake([
            self::API.'/examinations/grouped*' => Http::response([
                'success' => false,
                'message' => 'Terjadi kesalahan internal server.',
                'error' => ['code' => 'INTERNAL_SERVER_ERROR', 'details' => []],
            ], 500),
            self::API.'/examinations*' => Http::response([
                ...$this->envelope([
                    ['id' => 10, 'name' => 'Leukosit', 'status' => 'ACTIVE', 'category' => ['id' => 2, 'name' => 'Hematologi Rutin', 'unit' => ['id' => 1, 'name' => 'LABORATORIUM']]],
                    ['id' => 20, 'name' => 'Thorax PA', 'status' => 'ACTIVE', 'category' => ['id' => 5, 'name' => 'Thorax', 'unit' => ['id' => 3, 'name' => 'RADIOLOGI']]],
                ]),
                'meta' => ['page' => 1, 'limit' => 100, 'total' => 2, 'totalPages' => 1],
            ]),
            self::API.'/mcu-packages/1' => Http::response($this->envelope([
                'id' => 1, 'code' => 'KMU01', 'name' => 'Paket', 'price' => 1000, 'status' => 'ACTIVE', 'examinations' => [['id' => 20]],
            ])),
        ]);

        $this->withCmsSession()
            ->get('/cms/mcu-packages/1/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/mcu-packages/form')
                ->where('tree.0.name', 'LABORATORIUM')
                ->where('tree.0.categories.0.items.0.checked', false)
                ->where('tree.1.name', 'RADIOLOGI')
                ->where('tree.1.categories.0.items.0.checked', true));
    }

    public function test_master_data_is_cached_until_data_changes(): void
    {
        Http::fake([
            self::API.'/companies?*' => Http::response($this->paginated([['id' => 1, 'name' => 'PT.A']], 1)),
            self::API.'/companies/1/status' => Http::response($this->envelope([])),
        ]);

        $this->withCmsSession()->get('/cms/patients/create')->assertOk();
        $this->withCmsSession()->get('/cms/patients/create')->assertOk();
        Http::assertSentCount(1);

        // Perubahan data membuang cache, jadi dropdown diambil ulang.
        $this->withCmsSession()->patch('/cms/companies/1/status', ['status' => 'INACTIVE']);
        $this->withCmsSession()->get('/cms/patients/create')->assertOk();
        Http::assertSentCount(3);
    }

    public function test_creating_mcu_package_casts_numbers(): void
    {
        Http::fake([self::API.'/mcu-packages' => Http::response($this->envelope(['id' => 5], 'Paket dibuat.'), 201)]);

        $this->withCmsSession()
            ->post('/cms/mcu-packages', [
                'code' => 'KMU-EXEC-01',
                'name' => 'Paket Executive',
                'price' => '1850000',
                'status' => 'DRAFT',
                'examinationIds' => ['1', '2'],
            ])
            ->assertRedirect('/cms/mcu-packages/5');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['price'] === 1850000.0 && $request['examinationIds'] === [1, 2]);
    }

    public function test_new_package_code_is_generated_and_used_codes_are_rejected(): void
    {
        Http::fake([
            self::API.'/mcu-packages?*' => Http::response($this->paginated([['id' => 1, 'code' => 'KMU-007'], ['id' => 2, 'code' => 'KMU-012'], ['id' => 3, 'code' => 'EXEC01']], 3)),
            self::API.'/examinations/grouped*' => Http::response($this->envelope([])),
            self::API.'/mcu-packages' => Http::response($this->envelope(['id' => 5]), 201),
        ]);

        $this->withCmsSession()
            ->get('/cms/mcu-packages/create')
            ->assertInertia(fn (Assert $page) => $page
                ->where('suggestedCode', 'KMU-013')
                ->where('usedCodes', ['KMU-007', 'KMU-012', 'EXEC01']));

        $this->withCmsSession()
            ->post('/cms/mcu-packages', ['code' => 'kmu-012', 'name' => 'Paket Baru', 'price' => 100000, 'status' => 'DRAFT'])
            ->assertSessionHasErrors(['code' => 'Kode paket sudah terpakai. Gunakan kode lain.']);

        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
    }

    public function test_creating_company_sends_store_company_request(): void
    {
        Http::fake([self::API.'/companies' => Http::response($this->envelope(['id' => 10], 'Perusahaan dibuat.'), 201)]);

        $this->withCmsSession()
            ->post('/cms/companies', [
                'code' => 'COMP-010',
                'name' => 'PT Sejahtera Medika Utama',
                'address' => 'Jl. Gatot Subroto Kav. 21, Jakarta Selatan',
                'phone' => '0215201234',
                'contactEmail' => 'hrd@sejahtera.example.test',
                'picName' => '',
                'picPhone' => '',
                'cooperationType' => 'MOU',
                'contractNumber' => 'MOU/KSH/2026/010',
                'cooperationStartDate' => '2026-11-01',
                'cooperationEndDate' => '2027-10-31',
                'cooperationNotes' => '',
                'status' => 'ACTIVE',
            ])
            ->assertRedirect('/cms/companies/10');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request['code'] === 'COMP-010'
            && $request['contactEmail'] === 'hrd@sejahtera.example.test'
            && $request['cooperationEndDate'] === '2027-10-31'
            && $request['picName'] === null
            && $request['status'] === 'ACTIVE');
    }

    public function test_duplicate_company_code_returns_to_form_with_message(): void
    {
        Http::fake([self::API.'/companies' => Http::response([
            'success' => false,
            'message' => 'Kode perusahaan sudah digunakan.',
            'error' => ['code' => 'CONFLICT', 'details' => []],
        ], 409)]);

        $this->withCmsSession()
            ->from('/cms/companies/create')
            ->post('/cms/companies', [
                'code' => 'COMP-001',
                'name' => 'PT.A',
                'address' => 'Jl. Sudirman',
                'phone' => '0215550101',
                'contactEmail' => 'hrd@pta.example.test',
                'cooperationType' => 'MOU',
                'status' => 'ACTIVE',
            ])
            ->assertRedirect('/cms/companies/create');
    }

    public function test_company_package_assignment_uses_put(): void
    {
        Http::fake([self::API.'/companies/1/mcu-packages' => Http::response($this->envelope([]))]);

        $this->withCmsSession()
            ->put('/cms/companies/1/mcu-packages', [
                'packages' => [['mcuPackageId' => 1, 'customPrice' => 1100000, 'status' => 'ACTIVE']],
            ])
            ->assertRedirect('/cms/companies/1');

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && $request['packages'][0]['mcuPackageId'] === 1);
    }

    public function test_forbidden_backend_action_returns_with_message(): void
    {
        Http::fake([self::API.'/examinations/3/status' => Http::response([
            'success' => false,
            'message' => 'Anda tidak memiliki izin.',
            'error' => ['code' => 'FORBIDDEN', 'details' => []],
        ], 403)]);

        $this->withCmsSession()
            ->from('/cms/examinations')
            ->patch('/cms/examinations/3/status', ['status' => 'INACTIVE'])
            ->assertRedirect('/cms/examinations');
    }

    public function test_backend_error_on_page_load_shows_error_page(): void
    {
        Http::fake([self::API.'/companies/999' => Http::response([
            'success' => false,
            'message' => 'Data atau endpoint tidak ditemukan.',
            'error' => ['code' => 'NOT_FOUND', 'details' => []],
        ], 404)]);

        $this->withCmsSession()
            ->get('/cms/companies/999/edit')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('area', 'cms'));
    }

    public function test_openapi_download_failure_shows_error_page_instead_of_server_error(): void
    {
        Http::fake([self::API.'/docs/openapi.yaml' => Http::response(['success' => false, 'message' => 'Dokumen tidak ditemukan.'], 404)]);

        $this->withCmsSession()
            ->get('/cms/openapi.yaml')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('message', 'Dokumen tidak ditemukan.'));
    }

    private function withCmsSession(string $role = 'SUPER_ADMIN'): self
    {
        return $this->withSession(['meidac.cms' => ['token' => 'cms-token', 'user' => ['id' => 2, 'name' => 'Petugas', 'role' => $role]]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function envelope(mixed $data, string $message = 'OK'): array
    {
        return ['success' => true, 'message' => $message, 'data' => $data];
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<string, mixed>
     */
    private function paginated(array $items, int $total): array
    {
        return [...$this->envelope($items), 'meta' => ['page' => 1, 'limit' => 15, 'total' => $total, 'totalPages' => 1]];
    }
}
