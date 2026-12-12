<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Cms\McuPackageController;
use App\Models\ArchivedCompany;
use App\Models\ArchivedMcuPackage;
use App\Models\CompanyInvoice;
use App\Models\McuPackageAddon;
use App\Models\TrashedPatient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CmsTest extends TestCase
{
    use RefreshDatabase;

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
        // FO-5: Front Office boleh melihat/menambah perusahaan & paket, tetapi tidak mengubah atau menghapus.
        $this->withCmsSession('REGISTRATION')->get('/cms/examinations')->assertForbidden();
        $this->withCmsSession('REGISTRATION')->get('/cms/companies/1/edit')->assertForbidden();
        $this->withCmsSession('REGISTRATION')->get('/cms/mcu-packages/1/edit')->assertForbidden();
        $this->withCmsSession('DOCTOR')->get('/cms/companies')->assertForbidden();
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

    public function test_patient_list_skips_trashed_patients_without_an_empty_first_page(): void
    {
        // 15 pasien terbaru di Sampah: halaman 1 tetap berisi pasien lain, bukan kosong.
        $rows = array_map(fn (int $id) => ['id' => $id, 'fullName' => "Pasien {$id}"], range(20, 1));
        Http::fake([self::API.'/cms/patients*' => Http::response($this->paginated($rows, 20))]);
        foreach (range(20, 6) as $id) {
            TrashedPatient::query()->create(['patient_id' => $id, 'name' => "Pasien {$id}", 'reason' => 'Data uji']);
        }

        $this->withCmsSession()
            ->get('/cms/patients')
            ->assertInertia(fn (Assert $page) => $page
                ->has('patients.items', 5)
                ->where('patients.items.0.fullName', 'Pasien 5')
                ->where('patients.meta.total', 5)
                ->where('patients.meta.totalPages', 1));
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

    public function test_package_checklist_hides_treadmill_because_it_is_a_paid_addon(): void
    {
        Http::fake([self::API.'/examinations/grouped*' => Http::response($this->envelope([
            ['id' => 1, 'name' => 'LABORATORIUM', 'categories' => [['id' => 2, 'name' => 'Hematologi', 'examinations' => [['id' => 10, 'name' => 'Leukosit']]]]],
            ['id' => 4, 'name' => 'TREADMILL', 'categories' => [['id' => 7, 'name' => 'Exercise Test', 'examinations' => [['id' => 40, 'name' => 'Treadmill Exercise Test']]]]],
        ]))]);

        $this->withCmsSession()
            ->get('/cms/mcu-packages/create')
            ->assertInertia(fn (Assert $page) => $page->has('tree', 1)->where('tree.0.name', 'LABORATORIUM'));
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
            self::API.'/cms/patients/1' => Http::response($this->envelope(['id' => 1, 'fullName' => 'Andi', 'nik' => '3171012005950001'])),
        ]);

        // Form ubah pasien: data pasien selalu diambil, dropdown perusahaan dari cache.
        $this->withCmsSession()->get('/cms/patients/1/edit')->assertOk();
        $this->withCmsSession()->get('/cms/patients/1/edit')->assertOk();
        Http::assertSentCount(3);

        // Perubahan data membuang cache, jadi dropdown diambil ulang.
        $this->withCmsSession()->patch('/cms/companies/1/status', ['status' => 'INACTIVE']);
        $this->withCmsSession()->get('/cms/patients/1/edit')->assertOk();
        Http::assertSentCount(6);
    }

    public function test_creating_mcu_package_saves_treadmill_price_and_visus_check_locally(): void
    {
        Http::fake([self::API.'/mcu-packages' => Http::response($this->envelope(['id' => 5], 'Paket dibuat.'), 201)]);

        $this->withCmsSession()
            ->post('/cms/mcu-packages', [
                'code' => 'KMU-EXEC-02',
                'name' => 'Paket Executive',
                'price' => '1850000',
                'status' => 'DRAFT',
                'treadmillEnabled' => true,
                'treadmillPrice' => '450000',
                'visusEnabled' => true,
                'isGeneral' => true,
            ])
            ->assertRedirect('/cms/mcu-packages/5');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && ! isset($request['treadmillEnabled']) && ! isset($request['visusEnabled']) && ! isset($request['isGeneral']));
        $this->assertSame([5], McuPackageAddon::generalPackageIds());
        $this->assertSame(['treadmill' => 450000.0], McuPackageAddon::pricesFor(5));
        $this->assertTrue(McuPackageAddon::includesVisus(5));
        $this->assertNull(McuPackageAddon::query()->where('mcu_package_id', 5)->value('visus_price'));
    }

    public function test_company_package_joins_its_owner_contract_and_is_hidden_from_other_companies(): void
    {
        Http::fake([
            self::API.'/mcu-packages' => Http::response($this->envelope(['id' => 5], 'Paket dibuat.'), 201),
            self::API.'/companies?*' => Http::response($this->envelope([['id' => 2, 'name' => 'PT. Lycon'], ['id' => 3, 'name' => 'PT. Lain']])),
            self::API.'/companies/2/mcu-packages' => Http::sequence()
                ->push($this->envelope([['mcuPackageId' => 1, 'customPrice' => 900000, 'status' => 'ACTIVE', 'effectiveFrom' => '2026-01-01T00:00:00.000Z']]))
                ->push($this->envelope([])),
            self::API.'/companies/3/mcu-packages' => Http::response($this->envelope([])),
            self::API.'/companies/3' => Http::response($this->envelope(['id' => 3, 'name' => 'PT. Lain'])),
            self::API.'/mcu-packages?*' => Http::response($this->envelope([['id' => 1, 'code' => 'A', 'name' => 'Paket A', 'price' => 1], ['id' => 5, 'code' => 'L', 'name' => 'Paket Lycon', 'price' => 1]])),
        ]);

        $this->withCmsSession()
            ->post('/cms/mcu-packages', ['code' => 'KMU-LYC', 'name' => 'Paket Lycon', 'price' => '1500000', 'status' => 'ACTIVE', 'ownerCompanyId' => 2, 'isGeneral' => true])
            ->assertRedirect('/cms/mcu-packages/5');

        $addon = McuPackageAddon::query()->where('mcu_package_id', 5)->sole();
        $this->assertSame(2, $addon->owner_company_id);
        $this->assertSame('PT. Lycon', $addon->owner_company_name);
        $this->assertFalse($addon->is_general);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && ! isset($request['ownerCompanyId']));
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/companies/2/mcu-packages')
            && $request['packages'] === [
                ['mcuPackageId' => 1, 'customPrice' => 900000.0, 'status' => 'ACTIVE', 'effectiveFrom' => '2026-01-01'],
                ['mcuPackageId' => 5, 'customPrice' => 1500000.0, 'status' => 'ACTIVE'],
            ]);

        $this->assertSame([5 => 'PT. Lycon'], McuPackageAddon::ownerNames());
        $this->withCmsSession()
            ->get('/cms/companies/3')
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('availablePackages', 1)
                ->where('availablePackages.0.id', 1)));
    }

    public function test_enabled_treadmill_requires_a_price(): void
    {
        $this->withCmsSession()
            ->post('/cms/mcu-packages', ['code' => 'KMU-X', 'name' => 'Paket', 'price' => '100000', 'status' => 'DRAFT', 'treadmillEnabled' => true, 'treadmillPrice' => ''])
            ->assertSessionHasErrors(['treadmillPrice' => 'Isi harga tambahan Treadmill.']);

        Http::assertNothingSent();
    }

    public function test_visus_is_saved_with_the_checklist_when_editing_a_package(): void
    {
        Http::fake([self::API.'/mcu-packages/5/examinations' => Http::response($this->envelope(['id' => 5]))]);
        McuPackageAddon::factory()->create(['mcu_package_id' => 5, 'treadmill_price' => 450000, 'visus_enabled' => false]);

        $this->withCmsSession()
            ->put('/cms/mcu-packages/5/examinations', ['examinationIds' => [1, 2], 'visusEnabled' => true])
            ->assertRedirect('/cms/mcu-packages/5');

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && $request['examinationIds'] === [1, 2] && ! isset($request['visusEnabled']));
        $this->assertTrue(McuPackageAddon::includesVisus(5));
        $this->assertSame(['treadmill' => 450000.0], McuPackageAddon::pricesFor(5));
    }

    public function test_editing_package_data_keeps_the_visus_check(): void
    {
        Http::fake([self::API.'/mcu-packages*' => Http::response($this->envelope(['id' => 5, 'code' => 'KMU-5', 'name' => 'Paket']))]);
        McuPackageAddon::factory()->create(['mcu_package_id' => 5, 'visus_enabled' => true]);

        $this->withCmsSession()
            ->patch('/cms/mcu-packages/5', ['code' => 'KMU-5', 'name' => 'Paket', 'price' => '100000', 'status' => 'ACTIVE', 'treadmillEnabled' => false])
            ->assertRedirect('/cms/mcu-packages/5');

        $this->assertTrue(McuPackageAddon::includesVisus(5));
        $this->assertSame(['treadmill' => null], McuPackageAddon::pricesFor(5));
        // Penanda paket umum tidak berubah bila tidak dikirim.
        $this->assertSame([], McuPackageAddon::generalPackageIds());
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

    public function test_package_detail_accepts_price_history_wrapped_in_an_object(): void
    {
        Http::fake([
            self::API.'/mcu-packages/5/price-histories' => Http::response($this->envelope([
                'priceHistories' => [['id' => 1, 'oldPrice' => 150000, 'newPrice' => 200000, 'version' => 2]],
                'versions' => [['version' => 1]],
            ])),
            self::API.'/mcu-packages/5' => Http::response($this->envelope(['id' => 5, 'code' => 'KMU005', 'name' => 'UMUM', 'price' => 200000, 'status' => 'ACTIVE'])),
            self::API.'/examinations/grouped*' => Http::response($this->envelope([])),
        ]);

        $this->withCmsSession()
            ->get('/cms/mcu-packages/5')
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/mcu-packages/show')
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->has('priceHistories', 1)
                    ->where('priceHistories.0.newPrice', 200000)));
    }

    public function test_price_history_rows_are_always_a_list(): void
    {
        $this->assertSame([['id' => 1]], McuPackageController::priceHistoryRows([['id' => 1]]));
        $this->assertSame([['id' => 2]], McuPackageController::priceHistoryRows(['items' => [['id' => 2]], 'meta' => ['total' => 1]]));
        $this->assertSame([], McuPackageController::priceHistoryRows(['package' => ['id' => 5]]));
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

    public function test_deleting_package_deactivates_it_and_hides_it_everywhere(): void
    {
        Http::fake([
            self::API.'/mcu-packages/5' => Http::response($this->envelope(['id' => 5, 'code' => 'MCU-005', 'name' => 'Paket Lama', 'status' => 'ACTIVE'])),
            self::API.'/mcu-packages/5/status' => Http::response($this->envelope(['id' => 5, 'status' => 'INACTIVE'])),
            self::API.'/mcu-packages?*' => Http::response($this->paginated([
                ['id' => 5, 'code' => 'MCU-005', 'name' => 'Paket Lama', 'status' => 'ACTIVE'],
                ['id' => 6, 'code' => 'MCU-006', 'name' => 'Paket Baru', 'status' => 'ACTIVE'],
            ], 2)),
        ]);

        $this->withCmsSession()
            ->delete('/cms/mcu-packages/5')
            ->assertRedirect('/cms/mcu-packages')
            ->assertSessionHas('inertia.flash_data.success', 'Paket Paket Lama dihapus.');

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/mcu-packages/5/status')
            && $request['status'] === 'INACTIVE');
        $this->assertTrue(ArchivedMcuPackage::isArchived(5));

        $this->withCmsSession()
            ->get('/cms/mcu-packages')
            ->assertInertia(fn (Assert $page) => $page
                ->has('packages.items', 1)
                ->where('packages.items.0.id', 6)
                ->where('packages.meta.total', 1));

        $this->withCmsSession()->get('/cms/mcu-packages/5')->assertNotFound();
        $this->withCmsSession()->delete('/cms/mcu-packages/5')->assertNotFound();
    }

    public function test_deleting_company_deactivates_it_hides_it_and_is_blocked_by_unpaid_invoices(): void
    {
        Http::fake([
            self::API.'/companies/9' => Http::response($this->envelope(['id' => 9, 'code' => 'PRS-009', 'name' => 'PT. Lama', 'status' => 'ACTIVE'])),
            self::API.'/companies/9/status' => Http::response($this->envelope(['id' => 9, 'status' => 'INACTIVE'])),
            self::API.'/companies?*' => Http::response($this->paginated([
                ['id' => 9, 'code' => 'PRS-009', 'name' => 'PT. Lama', 'status' => 'ACTIVE'],
                ['id' => 10, 'code' => 'PRS-010', 'name' => 'PT. Baru', 'status' => 'ACTIVE'],
            ], 2)),
        ]);

        // Masih ada invoice belum lunas: ditolak, kembali ke halaman perusahaan.
        $invoice = CompanyInvoice::query()->create([
            'number' => 'INV/KMU/2026/12/0001', 'company_id' => 9, 'company_name' => 'PT. Lama', 'period' => '2026-12',
            'lines' => [], 'participants_count' => 1, 'total' => 100000, 'status' => InvoiceStatus::Issued,
            'issued_at' => now(), 'due_at' => now()->addDays(30),
        ]);
        $this->withCmsSession()->delete('/cms/companies/9')->assertRedirect('/cms/companies/9');
        $this->assertFalse(ArchivedCompany::isArchived(9));

        $invoice->update(['status' => InvoiceStatus::Paid, 'paid_at' => now()]);

        $this->withCmsSession()
            ->delete('/cms/companies/9')
            ->assertRedirect('/cms/companies')
            ->assertSessionHas('inertia.flash_data.success', 'Perusahaan PT. Lama dihapus.');

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/companies/9/status')
            && $request['status'] === 'INACTIVE');
        $this->assertTrue(ArchivedCompany::isArchived(9));

        $this->withCmsSession()
            ->get('/cms/companies')
            ->assertInertia(fn (Assert $page) => $page
                ->has('companies.items', 1)
                ->where('companies.items.0.id', 10)
                ->where('companies.meta.total', 1));

        $this->withCmsSession()->get('/cms/companies/9')->assertNotFound();
        $this->withCmsSession()->delete('/cms/companies/9')->assertNotFound();
        $this->withCmsSession('REGISTRATION')->delete('/cms/companies/10')->assertForbidden();
    }

    public function test_patients_of_a_deleted_company_can_be_moved_or_trashed(): void
    {
        ArchivedCompany::query()->create(['company_id' => 9, 'code' => 'PRS-009', 'name' => 'PT. Lama']);
        $patients = [
            ['id' => 31, 'fullName' => 'Andi', 'nik' => '3171012005950001', 'phone' => '0811', 'address' => 'Jl. A', 'currentEmployment' => ['companyId' => 9, 'position' => 'Operator']],
            ['id' => 32, 'fullName' => 'Budi', 'nik' => '3171012005950002', 'phone' => '0812', 'address' => 'Jl. B', 'currentEmployment' => ['companyId' => 9]],
        ];
        Http::fake(fn (Request $request) => $request->method() === 'PATCH'
            ? Http::response($this->envelope(['id' => 31]))
            : (str_contains($request->url(), '/cms/patients')
                ? Http::response($this->paginated($patients, 2))
                : Http::response($this->paginated([['id' => 10, 'name' => 'PT. Baru', 'status' => 'ACTIVE']], 1))));

        $this->withCmsSession()->get('/cms/perusahaan-terhapus')
            ->assertInertia(fn (Assert $page) => $page->component('cms/companies/archived')->where('companies.0.patients', 2));
        $this->withCmsSession('REGISTRATION')->get('/cms/perusahaan-terhapus')->assertForbidden();

        // Pindahkan ke perusahaan aktif: data pasien di backend diperbarui.
        $this->withCmsSession()->post('/cms/perusahaan-terhapus/9/rapikan', ['action' => 'move', 'target_company_id' => 10])->assertRedirect('/cms/perusahaan-terhapus');
        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && str_ends_with($request->url(), '/cms/patients/31') && $request['companyId'] === 10 && $request['position'] === 'Operator');

        // Data uji: semua pasien ke Sampah.
        $this->withCmsSession()->post('/cms/perusahaan-terhapus/9/rapikan', ['action' => 'trash'])->assertRedirect('/cms/perusahaan-terhapus');
        $this->assertTrue(TrashedPatient::isTrashed(31));
        $this->assertTrue(TrashedPatient::isTrashed(32));
    }

    public function test_only_super_user_can_delete_packages(): void
    {
        Http::fake();

        $this->withCmsSession('REGISTRATION')->delete('/cms/mcu-packages/5')->assertForbidden();

        Http::assertNothingSent();
        $this->assertFalse(ArchivedMcuPackage::isArchived(5));
    }

    public function test_new_company_code_is_generated_and_used_codes_are_rejected(): void
    {
        Http::fake([
            self::API.'/companies?*' => Http::response($this->paginated([['id' => 1, 'code' => 'COMP-001'], ['id' => 2, 'code' => 'COMP-009']], 2)),
            self::API.'/companies' => Http::response($this->envelope(['id' => 10]), 201),
        ]);

        $this->withCmsSession()
            ->get('/cms/companies/create')
            ->assertInertia(fn (Assert $page) => $page
                ->where('suggestedCode', 'COMP-010')
                ->where('usedCodes', ['COMP-001', 'COMP-009']));

        $this->withCmsSession()
            ->post('/cms/companies', ['code' => 'comp-009', 'name' => 'PT Baru', 'cooperationType' => 'MOU', 'status' => 'ACTIVE'])
            ->assertSessionHasErrors(['code' => 'Kode perusahaan sudah terpakai. Gunakan kode lain.']);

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

    public function test_front_office_can_add_a_company(): void
    {
        Http::fake([self::API.'/companies' => Http::response($this->envelope(['id' => 11], 'Perusahaan dibuat.'), 201)]);

        // FO-5: Front Office menambah perusahaan sendiri tanpa menunggu Super User.
        $this->withCmsSession('REGISTRATION')
            ->post('/cms/companies', [
                'code' => 'COMP-011',
                'name' => 'PT Kontraktor Baru',
                'address' => 'Jl. Tambang 1, Sorowako',
                'phone' => '0215201235',
                'contactEmail' => 'hrd@kontraktor.example.test',
                'cooperationType' => 'MOU',
                'contractNumber' => 'MOU/KSH/2026/011',
                'cooperationStartDate' => '2026-12-01',
                'cooperationEndDate' => '2027-11-30',
                'status' => 'ACTIVE',
            ])
            ->assertRedirect('/cms/companies/11');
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
