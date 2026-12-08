<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PriceChangeType;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\ClinicSetting;
use App\Models\CompanyInvoice;
use App\Models\McuPackageAddon;
use App\Models\PatientVisit;
use App\Models\PriceChangeLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Role Finance Klinik: billing, piutang, laporan pendapatan, serta perubahan harga yang tercatat.
 */
class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://meidac-api.test/api/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.meidac.url' => 'https://meidac-api.test', 'clinic.treadmill_price' => 500000]);

        Http::fake([
            self::API.'/companies/1/mcu-packages' => Http::response(['success' => true, 'data' => [
                ['mcuPackageId' => 1, 'customPrice' => 1100000, 'status' => 'ACTIVE', 'mcuPackage' => ['id' => 1, 'code' => 'KMU01', 'name' => 'KMU01 CAV MALE', 'price' => 1250000]],
                ['mcuPackageId' => 2, 'customPrice' => null, 'status' => 'ACTIVE', 'mcuPackage' => ['id' => 2, 'code' => 'KMU02', 'name' => 'KMU02 CAV FEMALE', 'price' => 1250000]],
            ]]),
            self::API.'/companies/1' => Http::response(['success' => true, 'data' => ['id' => 1, 'name' => 'PT.A']]),
            self::API.'/mcu-packages/1' => Http::response(['success' => true, 'data' => ['id' => 1, 'code' => 'KMU01', 'name' => 'KMU01 CAV MALE', 'price' => 1250000]]),
        ]);
    }

    public function test_finance_lands_on_finance_home_and_can_open_its_pages(): void
    {
        $this->asStaff('FINANCE')->get('/cms')->assertRedirect('/cms/finance');

        $this->asStaff('FINANCE')->get('/cms/finance')->assertInertia(fn (Assert $page) => $page
            ->component('cms/finance/home')
            ->has('board.queue')
            ->has('stats'));

        foreach (['/cms/finance/piutang', '/cms/finance/laporan', '/cms/finance/harga', '/cms/finance/riwayat-harga', '/cms/front-office/billing', '/cms/front-office/billing/pasien'] as $url) {
            $this->asStaff('FINANCE')->get($url)->assertOk();
        }

        foreach (['/cms/front-office', '/cms/front-office/pendaftaran', '/cms/poli-mcu', '/cms/mcu-packages'] as $url) {
            $this->asStaff('FINANCE')->get($url)->assertForbidden();
        }
    }

    public function test_front_office_views_company_billing_but_only_finance_issues_and_marks_paid(): void
    {
        $invoice = $this->invoice();

        $this->asStaff('REGISTRATION')->get('/cms/front-office/billing')->assertOk();
        $this->asStaff('REGISTRATION')->post('/cms/front-office/billing', ['company_ids' => [1], 'period' => now()->format('Y-m')])->assertForbidden();
        $this->asStaff('REGISTRATION')->patch("/cms/front-office/billing/{$invoice->id}/lunas", ['paid_at' => today()->toDateString()])->assertForbidden();
        $this->asStaff('REGISTRATION')->get('/cms/finance/piutang')->assertForbidden();

        $this->asStaff('FINANCE')->patch("/cms/front-office/billing/{$invoice->id}/lunas", ['paid_at' => today()->toDateString()])->assertRedirect();
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
    }

    public function test_front_office_still_receives_patient_payments(): void
    {
        $visit = PatientVisit::factory()->create(['status' => VisitStatus::Done, 'mcu_package_name' => 'KMU01', 'package_price' => 900000]);

        $this->asStaff('REGISTRATION')
            ->patch("/cms/front-office/billing/pasien/{$visit->id}/lunas", ['payment_method' => PaymentMethod::Cash->value])
            ->assertRedirect("/cms/front-office/billing/pasien/{$visit->id}/kwitansi");

        $this->assertTrue($visit->fresh()->isPaid());
    }

    public function test_receivables_group_unpaid_invoices_by_age(): void
    {
        $this->invoice(['issued_at' => today()->subDays(10), 'total' => 1000000]);
        $this->invoice(['issued_at' => today()->subDays(45), 'total' => 2000000]);
        $this->invoice(['issued_at' => today()->subDays(120), 'total' => 500000, 'company_id' => 2, 'company_name' => 'PT.B']);
        $this->invoice(['status' => InvoiceStatus::Paid, 'paid_at' => today()]);

        $this->asStaff('FINANCE')->get('/cms/finance/piutang')->assertInertia(fn (Assert $page) => $page
            ->component('cms/finance/receivables')
            ->has('invoices', 3)
            ->where('aging.0.total', 1000000)
            ->where('aging.1.total', 2000000)
            ->where('aging.2.count', 0)
            ->where('aging.3.total', 500000)
            ->where('companies.0.companyName', 'PT.A')
            ->where('companies.0.total', 3000000)
            ->where('companies.1.oldestDays', 120)
            ->where('invoices.0.isOverdue', true));
    }

    public function test_revenue_report_sums_cash_received_and_exports_csv(): void
    {
        PatientVisit::factory()->create(['status' => VisitStatus::Done, 'package_price' => 900000, 'treadmill_price' => 100000, 'paid_at' => now(), 'payment_method' => PaymentMethod::Qris, 'receipt_number' => 'KWT/1']);
        PatientVisit::factory()->create(['status' => VisitStatus::Done, 'purpose' => VisitPurpose::General, 'consultation_fee' => 150000, 'paid_at' => now(), 'payment_method' => PaymentMethod::Cash, 'receipt_number' => 'KWT/2']);
        PatientVisit::factory()->create(['status' => VisitStatus::Done, 'package_price' => 500000, 'paid_at' => now()->subMonthsNoOverflow(2)]);
        $this->invoice(['status' => InvoiceStatus::Paid, 'paid_at' => today(), 'total' => 2000000]);
        $this->invoice(['total' => 700000]);

        $period = now()->format('Y-m');

        $this->asStaff('FINANCE')->get("/cms/finance/laporan?period={$period}")->assertInertia(fn (Assert $page) => $page
            ->component('cms/finance/reports')
            ->where('report.summary.patientPayments', 1150000)
            ->where('report.summary.invoicePayments', 2000000)
            ->where('report.summary.received', 3150000)
            ->where('report.summary.invoicesIssued', 2700000)
            ->where('report.byService.0.label', 'MCU perorangan')
            ->where('report.byService.0.total', 1000000)
            ->where('report.byMethod.1.label', 'Tunai')
            ->has('report.daily', 1));

        $csv = $this->asStaff('FINANCE')->get("/cms/finance/laporan/unduh?period={$period}")
            ->assertOk()
            ->assertDownload("laporan-pendapatan-{$period}.csv")
            ->streamedContent();

        $this->assertStringContainsString('"Total pendapatan diterima";;3150000', $csv);
        $this->assertStringContainsString('PT.A;2;2700000;1;2000000', $csv);
    }

    public function test_finance_changes_package_price_and_treadmill_with_a_logged_reason(): void
    {
        $this->asStaff('FINANCE')
            ->patch('/cms/finance/harga/paket/1', ['price' => 1300000, 'treadmill_enabled' => true, 'treadmill_price' => 400000, 'reason' => 'Penyesuaian harga reagen 2027'])
            ->assertRedirect();

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && $request->url() === self::API.'/mcu-packages/1'
            && $request['price'] == 1300000
            && $request['changeReason'] === 'Penyesuaian harga reagen 2027');

        $this->assertSame(400000.0, McuPackageAddon::pricesFor(1)['treadmill']);

        $package = PriceChangeLog::query()->where('type', PriceChangeType::Package)->sole();
        $this->assertSame('KMU01 · KMU01 CAV MALE', $package->subject);
        $this->assertSame('1250000.00', $package->old_price);
        $this->assertSame('1300000.00', $package->new_price);
        $this->assertSame('Petugas Uji', $package->changed_by);
        $this->assertSame('Finance Klinik', $package->changed_by_role);

        $treadmill = PriceChangeLog::query()->where('type', PriceChangeType::Treadmill)->sole();
        $this->assertSame('500000.00', $treadmill->old_price);
        $this->assertSame('400000.00', $treadmill->new_price);
    }

    public function test_price_change_requires_a_reason_and_unchanged_prices_are_not_logged(): void
    {
        $this->asStaff('FINANCE')
            ->patch('/cms/finance/harga/paket/1', ['price' => 1300000, 'treadmill_enabled' => false, 'reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->asStaff('FINANCE')
            ->patch('/cms/finance/harga/paket/1', ['price' => 1250000, 'treadmill_enabled' => true, 'treadmill_price' => 500000, 'reason' => 'Cek ulang saja'])
            ->assertRedirect();

        Http::assertNotSent(fn (Request $request) => $request->method() === 'PATCH');
        $this->assertSame(0, PriceChangeLog::count());
    }

    public function test_finance_changes_one_company_contract_price_and_keeps_the_others(): void
    {
        $this->asStaff('FINANCE')
            ->patch('/cms/finance/harga/perusahaan/1/paket/2', ['custom_price' => 1000000, 'reason' => 'Kontrak baru 2027'])
            ->assertRedirect();

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request['packages'][0]['customPrice'] == 1100000
            && $request['packages'][1]['mcuPackageId'] === 2
            && $request['packages'][1]['customPrice'] == 1000000);

        $log = PriceChangeLog::sole();
        $this->assertSame(PriceChangeType::CompanyPackage, $log->type);
        $this->assertSame('PT.A · KMU02 CAV FEMALE', $log->subject);
        $this->assertNull($log->old_price);
        $this->assertSame(1, $log->company_id);
    }

    public function test_consultation_fee_setting_is_logged_and_used_for_new_visits(): void
    {
        $old = ClinicSetting::consultationFee();

        $this->asStaff('FINANCE')
            ->patch('/cms/finance/harga/tarif-konsultasi', ['fee' => 175000, 'reason' => 'Tarif baru'])
            ->assertRedirect();

        $this->assertSame(175000.0, ClinicSetting::consultationFee());
        $log = PriceChangeLog::sole();
        $this->assertEquals($old, (float) $log->old_price);
        $this->assertSame('175000.00', $log->new_price);
    }

    public function test_price_history_filters_and_is_finance_only(): void
    {
        PriceChangeLog::factory()->create(['subject' => 'KMU01 · Paket A', 'changed_by' => 'Rina']);
        PriceChangeLog::factory()->create(['type' => PriceChangeType::ConsultationFee, 'subject' => 'Konsultasi', 'mcu_package_id' => null, 'changed_by' => 'Budi']);

        $this->asStaff('FINANCE')->get('/cms/finance/riwayat-harga?search=rina')->assertInertia(fn (Assert $page) => $page
            ->component('cms/finance/price-history')
            ->has('logs.items', 1)
            ->where('logs.items.0.changedBy', 'Rina'));

        $this->asStaff('FINANCE')->get('/cms/finance/riwayat-harga?type=CONSULTATION_FEE')->assertInertia(fn (Assert $page) => $page
            ->has('logs.items', 1)
            ->where('logs.items.0.subject', 'Konsultasi'));

        $this->asStaff('SUPER_ADMIN')->get('/cms/finance/riwayat-harga')->assertOk();
        $this->asStaff('DOCTOR')->get('/cms/finance/riwayat-harga')->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function invoice(array $attributes = []): CompanyInvoice
    {
        $issuedAt = $attributes['issued_at'] ?? today();

        return CompanyInvoice::create([
            'number' => 'INV/'.fake()->unique()->numberBetween(1, 9999),
            'company_id' => 1,
            'company_name' => 'PT.A',
            'period' => now()->format('Y-m'),
            'lines' => [],
            'participants_count' => 1,
            'total' => 1100000,
            'status' => InvoiceStatus::Issued,
            'issued_at' => $issuedAt,
            'due_at' => $issuedAt->copy()->addDays(30),
            ...$attributes,
        ]);
    }

    private function asStaff(string $role): self
    {
        return $this->withSession(['meidac.cms' => ['token' => 'cms-token', 'user' => ['id' => 2, 'name' => 'Petugas Uji', 'role' => $role]]]);
    }
}
