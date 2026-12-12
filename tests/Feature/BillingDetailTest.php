<?php

namespace Tests\Feature;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\CompanyInvoice;
use App\Models\PatientVisit;
use App\Services\Mcu\ExaminationForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Rincian tagihan: invoice perusahaan per pasien (MCU & Kontrol), pasien dengan 2 paket
 * (ditanggung perusahaan + bayar sendiri), dan isian visus jauh.
 */
class BillingDetailTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://meidac-api.test/api/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.meidac.url' => 'https://meidac-api.test']);

        Http::fake([
            self::API.'/cms/patients/7' => Http::response($this->envelope($this->patient())),
            self::API.'/companies/1/mcu-packages' => Http::response($this->envelope([
                ['mcuPackageId' => 1, 'customPrice' => 1100000, 'status' => 'ACTIVE', 'mcuPackage' => ['id' => 1, 'code' => 'KMU01', 'name' => 'KMU01 CAV MALE', 'price' => 1250000]],
            ])),
            self::API.'/mcu-packages/*' => Http::response($this->envelope(['id' => 1, 'examinations' => [
                ['name' => 'Leukosit', 'category' => ['name' => 'Hematologi Rutin', 'unit' => ['name' => 'LABORATORIUM']]],
            ]])),
            self::API.'/mcu-packages*' => Http::response($this->envelope([
                ['id' => 1, 'code' => 'KMU01', 'name' => 'KMU01 CAV MALE', 'price' => 1250000, 'status' => 'ACTIVE'],
            ])),
        ]);
    }

    public function test_invoice_bills_company_control_visits_and_lists_every_patient(): void
    {
        $this->companyVisit(['patient_name' => 'Andi MCU', 'queue_sequence' => 1, 'package_price' => 1100000, 'includes_treadmill' => true, 'treadmill_price' => 500000]);
        $this->companyVisit([
            'patient_name' => 'Budi Kontrol', 'purpose' => VisitPurpose::Control, 'queue_sequence' => 1, 'destination_poli' => 'Poli Penyakit Dalam',
            'mcu_package_name' => null, 'package_price' => null, 'consultation_fee' => 100000,
        ]);
        $period = now()->format('Y-m');

        // Kontrol karyawan perusahaan masuk invoice, tidak ditagih di kasir.
        $this->asStaff('FINANCE')
            ->get("/cms/front-office/billing/pasien?period={$period}")
            ->assertInertia(fn (Assert $page) => $page->has('unpaid', 0));

        $this->asStaff('FINANCE')
            ->get("/cms/front-office/billing/pratinjau/1?period={$period}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/front-office/billing/invoice')
                ->where('invoice.total', 1700000)
                ->where('invoice.lines', fn ($lines) => collect($lines)->pluck('description')->all() === ['MCU KMU01 CAV MALE', 'Tambahan Treadmill', 'Kontrol Poli Penyakit Dalam'])
                ->has('invoice.items', 2)
                ->where('invoice.items.0.patientName', 'Andi MCU')
                ->where('invoice.items.0.purpose', 'MCU')
                ->where('invoice.items.0.service', 'KMU01 CAV MALE')
                ->where('invoice.items.0.treadmill', 'Tambahan')
                ->where('invoice.items.0.price', 1600000)
                ->where('invoice.items.1.purpose', 'Kontrol')
                ->where('invoice.items.1.service', 'Poli Penyakit Dalam')
                ->where('invoice.items.1.treadmill', null));

        $this->asStaff('FINANCE')->post('/cms/front-office/billing', ['company_ids' => [1], 'period' => $period])->assertRedirect();

        $invoice = CompanyInvoice::sole();
        $this->asStaff('FINANCE')
            ->get("/cms/front-office/billing/{$invoice->id}")
            ->assertInertia(fn (Assert $page) => $page->has('invoice.items', 2)->where('invoice.items.1.patientName', 'Budi Kontrol'));
    }

    public function test_front_office_registers_a_self_paid_second_package_for_an_employee(): void
    {
        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/pendaftaran?patient=7')
            ->assertInertia(fn (Assert $page) => $page
                ->where('packageOptions.contracted', true)
                ->where('selfPayOptions.contracted', false)
                ->where('selfPayOptions.options.0.price', 1250000));

        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', $this->mcuRegistration())->assertSessionHasNoErrors();
        $this->asStaff('REGISTRATION')->post('/cms/front-office/pendaftaran', [...$this->mcuRegistration(), 'self_pay' => true])->assertSessionHasNoErrors();

        [$companyPaid, $selfPaid] = PatientVisit::query()->orderBy('queue_sequence')->get()->all();
        $this->assertSame(1, $companyPaid->company_id);
        $this->assertSame('1100000.00', $companyPaid->package_price);
        $this->assertNull($companyPaid->is_self_pay);
        $this->assertSame(1, $selfPaid->company_id);
        $this->assertTrue($selfPaid->is_self_pay);
        $this->assertSame('PT.A', $selfPaid->company_name);
        $this->assertSame('1250000.00', $selfPaid->package_price);

        // Kasir hanya menagih paket pribadi; paket perusahaan tampil sebagai keterangan.
        $this->asStaff('REGISTRATION')
            ->get('/cms/front-office/billing/pasien')
            ->assertInertia(fn (Assert $page) => $page
                ->has('unpaid', 1)
                ->where('unpaid.0.id', $selfPaid->id)
                ->where('unpaid.0.total', 1250000)
                ->where('unpaid.0.payer', 'PATIENT')
                ->has('companyBilled', 1)
                ->where('companyBilled.0.id', $companyPaid->id)
                ->where('companyBilled.0.payer', 'COMPANY')
                ->where('companyBilled.0.companyName', 'PT.A')
                ->where('companyBilled.0.invoiceNumber', null)
                ->where('companyBilled.0.invoiceStatus', 'Ditagihkan setelah kunjungan selesai')
                ->has('unpaid.0.companyCovered', 1)
                ->where('unpaid.0.companyCovered.0.service', 'MCU KMU01 CAV MALE')
                ->where('unpaid.0.companyCovered.0.companyName', 'PT.A')
                ->where('unpaid.0.companyCovered.0.total', 1100000));

        $this->asStaff('REGISTRATION')->patch("/cms/front-office/billing/pasien/{$selfPaid->id}/lunas", ['payment_method' => 'CASH'])->assertRedirect();
        $this->asStaff('REGISTRATION')
            ->get("/cms/front-office/billing/pasien/{$selfPaid->id}/kwitansi")
            ->assertInertia(fn (Assert $page) => $page->where('receipt.total', 1250000)->has('receipt.companyCovered', 1));
    }

    public function test_cashier_switches_an_employee_between_self_pay_and_company_invoice(): void
    {
        $visit = $this->companyVisit(['status' => VisitStatus::Waiting, 'mcu_package_id' => 1, 'package_price' => 1100000, 'queue_sequence' => 1]);

        $this->asStaff('FINANCE')
            ->get('/cms/front-office/billing/pasien')
            ->assertInertia(fn (Assert $page) => $page->has('unpaid', 0)->where('companyBilled.0.canSwitchPayer', true));

        $this->asStaff('FINANCE')->patch("/cms/front-office/billing/pasien/{$visit->id}/penanggung", ['payer' => 'PATIENT'])->assertSessionHasNoErrors();

        $visit->refresh();
        $this->assertTrue($visit->is_self_pay);
        $this->assertSame('1250000.00', $visit->package_price);
        $this->asStaff('FINANCE')
            ->get('/cms/front-office/billing/pasien')
            ->assertInertia(fn (Assert $page) => $page->has('companyBilled', 0)->where('unpaid.0.id', $visit->id)->where('unpaid.0.canSwitchPayer', true));

        $this->asStaff('FINANCE')->patch("/cms/front-office/billing/pasien/{$visit->id}/penanggung", ['payer' => 'COMPANY'])->assertSessionHasNoErrors();
        $this->assertFalse($visit->refresh()->is_self_pay);
        $this->assertSame('1100000.00', $visit->package_price);

        // Sudah dibayar di kasir: penanggung tidak bisa diubah lagi.
        $visit->update(['is_self_pay' => true, 'paid_at' => now(), 'receipt_number' => 'KW-1']);
        $this->asStaff('FINANCE')->patch("/cms/front-office/billing/pasien/{$visit->id}/penanggung", ['payer' => 'COMPANY'])->assertSessionHasErrors('payer');
    }

    public function test_general_service_of_an_employee_can_be_moved_to_the_company_invoice(): void
    {
        $visit = $this->companyVisit([
            'patient_name' => 'Andi Umum', 'purpose' => VisitPurpose::General, 'queue_sequence' => 1, 'destination_poli' => 'Poli Umum',
            'mcu_package_name' => null, 'package_price' => null, 'consultation_fee' => 75000,
        ]);
        $period = now()->format('Y-m');

        // Bawaan Pelayanan Umum: bayar sendiri di kasir, tapi bisa dialihkan ke perusahaan.
        $this->asStaff('FINANCE')
            ->get("/cms/front-office/billing/pasien?period={$period}")
            ->assertInertia(fn (Assert $page) => $page->where('unpaid.0.id', $visit->id)->where('unpaid.0.payer', 'PATIENT')->where('unpaid.0.canSwitchPayer', true));

        $this->asStaff('FINANCE')->patch("/cms/front-office/billing/pasien/{$visit->id}/penanggung", ['payer' => 'COMPANY'])->assertSessionHasNoErrors();
        $this->assertFalse($visit->refresh()->is_self_pay);

        $this->asStaff('FINANCE')
            ->get("/cms/front-office/billing/pasien?period={$period}")
            ->assertInertia(fn (Assert $page) => $page->has('unpaid', 0)->where('companyBilled.0.id', $visit->id));

        $this->asStaff('FINANCE')
            ->get("/cms/front-office/billing/pratinjau/1?period={$period}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('invoice.total', 75000)
                ->where('invoice.lines.0.description', 'Pelayanan Umum')
                ->where('invoice.items.0.purpose', 'Pelayanan Umum'));
    }

    public function test_far_visus_keeps_right_left_and_glasses_for_normal_and_abnormal_answers(): void
    {
        $form = app(ExaminationForm::class);
        $item = collect($form->sections('L'))->flatMap(fn (array $section) => $section['items'])->firstWhere('key', 'mata.visus_jauh');
        $this->assertTrue($item['acuity']);

        $normal = $form->normalize(['mata__visus_jauh' => ['value' => 'Normal', 'right' => '6/6', 'left' => '6/6', 'glasses' => 'Tidak']], ExaminationForm::PHYSICAL, 'L');
        $this->assertSame(['value' => 'Normal', 'side' => null, 'note' => null, 'right' => '6/6', 'left' => '6/6', 'glasses' => 'Tidak'], $normal['mata.visus_jauh']);

        $answers = ['mata.visus_jauh' => ['value' => 'Kelainan', 'side' => null, 'note' => 'miopia', 'right' => '6/12', 'left' => '6/9', 'glasses' => 'Ya']];
        $this->assertSame(['Mata · Visus jauh' => 'Kelainan (Kanan 6/12, Kiri 6/9, berkacamata) – miopia'], $form->findings($answers, 'L'));

        $this->assertArrayHasKey('physical_exam.mata__visus_jauh.glasses', $form->rules('physical_exam', ExaminationForm::PHYSICAL, 'L'));
        $this->assertArrayNotHasKey('physical_exam.mata__visus_dekat.glasses', $form->rules('physical_exam', ExaminationForm::PHYSICAL, 'L'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function companyVisit(array $attributes): PatientVisit
    {
        return PatientVisit::factory()->create([
            'status' => VisitStatus::Done,
            'company_id' => 1,
            'company_name' => 'PT.A',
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
            'height_cm' => 170, 'weight_kg' => 90, 'waist_cm' => 95, 'systolic' => 120, 'diastolic' => 80, 'pulse' => 80,
        ];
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
