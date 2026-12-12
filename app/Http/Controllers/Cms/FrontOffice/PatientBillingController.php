<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Models\ArchivedCompany;
use App\Models\PatientVisit;
use App\Services\Mcu\McuPackageCatalog;
use App\Services\Meidac\MeidacApi;
use App\Support\ApiSession;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Billing pasien: pembayaran langsung MCU/Kontrol perorangan & Pelayanan Umum di kasir → kwitansi.
 * Bila pasien di hari yang sama juga punya kunjungan yang ditanggung perusahaan (mis. 2 paket MCU),
 * kunjungan itu ditampilkan sebagai keterangan agar kasir tahu mana yang masuk invoice.
 */
class PatientBillingController extends Controller
{
    public function index(Request $request, MeidacApi $api): Response
    {
        $period = $this->period($request);
        $start = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfDay();

        /** @var Collection<int, PatientVisit> $visits */
        $visits = PatientVisit::query()
            ->billedToPatient()
            ->whereBetween('visit_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->latest('visit_date')
            ->latest('registered_at')
            ->get();

        [$paid, $unpaid] = $visits->partition(fn (PatientVisit $visit) => $visit->isPaid());
        $covered = $this->companyCoveredVisits($visits);
        $present = fn (PatientVisit $visit) => $this->present($visit, $covered);

        // Pasien yang biayanya ditanggung perusahaan: hanya keterangan, penagihan lewat invoice perusahaan.
        $companyBilled = PatientVisit::query()
            ->with('invoice')
            ->billedToCompany()
            ->whereIn('status', VisitStatus::queued())
            ->whereBetween('visit_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->latest('visit_date')
            ->latest('registered_at')
            ->get();

        return Inertia::render('cms/front-office/billing/patients', [
            'period' => $period,
            'periods' => collect(range(0, 5))->map(fn (int $months) => now()->subMonthsNoOverflow($months)->format('Y-m')),
            'paymentMethods' => collect(PaymentMethod::cases())->map(fn (PaymentMethod $method) => ['value' => $method->value, 'label' => $method->label()]),
            'unpaid' => $unpaid->values()->map($present),
            'paid' => $paid->sortByDesc('paid_at')->values()->map($present),
            'companyBilled' => $companyBilled->map(fn (PatientVisit $visit) => $this->present($visit, collect())),
            // Perusahaan terdaftar untuk memindahkan tagihan pasien perusahaan yang dulu belum terdaftar (FO-1).
            'companies' => Inertia::defer(fn () => collect(ArchivedCompany::withoutArchived(rescue(fn () => $api->cachedGet('companies', ['status' => 'ACTIVE', 'limit' => 100])->array(), [], false)))
                ->map(fn (array $company) => ['id' => (int) $company['id'], 'name' => (string) ($company['name'] ?? '-')])
                ->values()),
        ]);
    }

    /**
     * Catat pembayaran pasien dan terbitkan nomor kwitansi.
     */
    public function markPaid(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        $data = $request->validate(['payment_method' => ['required', Rule::enum(PaymentMethod::class)]]);

        abort_unless($visit->isBilledToPatient(), 404, 'Kunjungan ini tidak dibayar langsung oleh pasien.');

        DB::transaction(function () use ($visit, $data, $session) {
            $visit = PatientVisit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($visit->isPaid()) {
                throw ValidationException::withMessages(['payment_method' => 'Kunjungan ini sudah dibayar.']);
            }

            $visit->update([
                'receipt_number' => PatientVisit::nextReceiptNumber(),
                'payment_method' => $data['payment_method'],
                'paid_at' => now(),
                'paid_by' => $session->name('cms'),
            ]);
        });

        Inertia::flash('success', "Pembayaran {$visit->patient_name} dicatat.");

        return to_route('cms.front-office.billing.patients.receipt', $visit);
    }

    /**
     * Alihkan penanggung biaya kunjungan karyawan perusahaan: bayar sendiri di kasir ↔ invoice perusahaan.
     * Harga paket MCU ikut berubah (harga umum ↔ harga kontrak perusahaan).
     */
    public function switchPayer(Request $request, PatientVisit $visit, McuPackageCatalog $packages): RedirectResponse
    {
        $data = $request->validate(['payer' => ['required', Rule::in(['PATIENT', 'COMPANY'])]]);
        $isSelfPay = $data['payer'] === 'PATIENT';

        DB::transaction(function () use ($visit, $isSelfPay, $packages) {
            $visit = PatientVisit::query()->lockForUpdate()->findOrFail($visit->id);

            if (! $visit->canSwitchPayer()) {
                throw ValidationException::withMessages(['payer' => 'Penanggung biaya tidak bisa diubah: kunjungan sudah dibayar, sudah masuk invoice, atau tidak terkait perusahaan.']);
            }

            if ($visit->isMcu()) {
                $package = $packages->find((int) $visit->mcu_package_id, $isSelfPay ? null : $visit->company_id);

                if ($package === null) {
                    throw ValidationException::withMessages(['payer' => 'Harga paket untuk penanggung ini tidak ditemukan.']);
                }

                $visit->package_price = (string) $package['price'];
            }

            $visit->is_self_pay = $isSelfPay;
            $visit->save();
        });

        Inertia::flash('success', $isSelfPay
            ? "{$visit->patient_name} dialihkan ke bayar sendiri di kasir."
            : "{$visit->patient_name} dialihkan ke invoice {$visit->company_name}.");

        return back();
    }

    /**
     * FO-1: kunjungan pasien yang perusahaannya dulu belum terdaftar (tagihan sementara ke pasien)
     * dipindahkan ke tagihan perusahaan yang sekarang sudah terdaftar. Harga kunjungan tidak berubah.
     */
    public function assignCompany(Request $request, PatientVisit $visit, MeidacApi $api): RedirectResponse
    {
        $data = $request->validate(['company_id' => ['required', 'integer']], ['company_id.required' => 'Pilih perusahaan.']);

        $company = rescue(fn () => $api->get("companies/{$data['company_id']}")->array(), null, false);

        if (! is_array($company) || ArchivedCompany::isArchived((int) $data['company_id'])) {
            throw ValidationException::withMessages(['company_id' => 'Perusahaan tidak ditemukan.']);
        }

        DB::transaction(function () use ($visit, $company) {
            $locked = PatientVisit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($locked->company_id !== null || $locked->isPaid() || $locked->company_invoice_id !== null) {
                throw ValidationException::withMessages(['company_id' => 'Tagihan ini tidak bisa dipindahkan: sudah terkait perusahaan, sudah dibayar, atau sudah masuk invoice.']);
            }

            $locked->company_id = (int) $company['id'];
            $locked->company_name = (string) ($company['name'] ?? $locked->company_name);
            $locked->is_self_pay = false;
            $locked->save();
        });

        Inertia::flash('success', "Tagihan {$visit->patient_name} dipindahkan ke {$company['name']}.");

        return back();
    }

    /**
     * Kwitansi pembayaran siap cetak.
     */
    public function receipt(PatientVisit $visit): Response
    {
        abort_unless($visit->isPaid(), 404, 'Kunjungan ini belum dibayar.');

        return Inertia::render('cms/front-office/billing/receipt', [
            'receipt' => [
                ...$this->present($visit, $this->companyCoveredVisits(new Collection([$visit]))),
                'lines' => $visit->billLines(),
                'paidBy' => $visit->paid_by,
            ],
        ]);
    }

    private function period(Request $request): string
    {
        $period = (string) $request->query('period', now()->format('Y-m'));

        return preg_match('/^\d{4}-\d{2}$/', $period) ? $period : now()->format('Y-m');
    }

    /**
     * Kunjungan di hari yang sama milik pasien yang sama, yang ditagihkan ke perusahaan (invoice).
     *
     * @param  Collection<int, PatientVisit>  $visits
     * @return SupportCollection<string, SupportCollection<int, PatientVisit>>
     */
    private function companyCoveredVisits(Collection $visits): SupportCollection
    {
        $patientIds = $visits->pluck('patient_id')->filter()->unique()->values();

        if ($patientIds->isEmpty()) {
            return collect();
        }

        return PatientVisit::query()
            ->with('invoice')
            ->whereIn('patient_id', $patientIds)
            ->whereBetween('visit_date', [$visits->min('visit_date')->copy()->startOfDay(), $visits->max('visit_date')->copy()->endOfDay()])
            ->billedToCompany()
            ->whereIn('status', VisitStatus::queued())
            ->orderBy('queue_sequence')
            ->get()
            ->groupBy(fn (PatientVisit $visit) => self::sameDayKey($visit));
    }

    private static function sameDayKey(PatientVisit $visit): string
    {
        return $visit->patient_id.'|'.$visit->visit_date->toDateString();
    }

    /**
     * @param  SupportCollection<string, SupportCollection<int, PatientVisit>>  $covered
     * @return array{id: string, queueNumber: string|null, purpose: string, visitDate: string, patientName: string|null, medicalRecordNumber: string|null, service: string, details: string, total: float, status: string, statusLabel: string, receiptNumber: string|null, paymentMethod: string|null, paidAt: string|null, payer: string, companyName: string|null, canSwitchPayer: bool, invoiceNumber: string|null, invoiceStatus: string|null, companyCovered: array<int, array{queueNumber: string|null, service: string, details: string, companyName: string|null, total: float, invoiceNumber: string|null}>}
     */
    private function present(PatientVisit $visit, SupportCollection $covered): array
    {
        return [
            'id' => $visit->id,
            'queueNumber' => $visit->queue_number,
            'purpose' => $visit->purpose->value,
            'visitDate' => $visit->visit_date->toDateString(),
            'patientName' => $visit->patient_name,
            'medicalRecordNumber' => $visit->medical_record_number,
            'service' => self::serviceOf($visit),
            'details' => collect($visit->billLines())->pluck('description')->implode(' · '),
            'total' => (float) $visit->totalPrice(),
            'status' => $visit->status->value,
            'statusLabel' => $visit->status->label(),
            'receiptNumber' => $visit->receipt_number,
            'paymentMethod' => $visit->payment_method?->label(),
            'paidAt' => $visit->paid_at?->toIso8601String(),
            // Penanggung biaya: pasien sendiri (kasir) atau perusahaan (invoice).
            'payer' => $visit->isBilledToCompany() ? 'COMPANY' : 'PATIENT',
            'companyName' => $visit->company_name,
            'canSwitchPayer' => $visit->canSwitchPayer(),
            // FO-1: pasien perusahaan belum terdaftar (tagihan sementara ke pasien) bisa dipindah ke perusahaan.
            'canAssignCompany' => $visit->company_id === null
                && in_array($visit->status, VisitStatus::queued(), true)
                && ! $visit->isPaid()
                && $visit->company_invoice_id === null,
            'invoiceNumber' => $visit->isBilledToCompany() ? $visit->invoice?->number : null,
            'invoiceStatus' => $visit->isBilledToCompany() ? match (true) {
                $visit->invoice === null => $visit->status === VisitStatus::Done ? 'Menunggu invoice terbit' : 'Ditagihkan setelah kunjungan selesai',
                $visit->invoice->status === InvoiceStatus::Paid => 'Invoice lunas',
                $visit->invoice->isOverdue() => 'Invoice lewat jatuh tempo',
                default => 'Invoice terbit, belum lunas',
            } : null,
            'companyCovered' => $visit->patient_id === null ? [] : $covered->get(self::sameDayKey($visit), collect())
                ->map(fn (PatientVisit $other) => [
                    'queueNumber' => $other->queue_number,
                    'service' => self::serviceOf($other),
                    'details' => collect($other->billLines())->pluck('description')->implode(' · '),
                    'companyName' => $other->company_name,
                    'total' => (float) $other->totalPrice(),
                    'invoiceNumber' => $other->invoice?->number,
                ])
                ->values()
                ->all(),
        ];
    }

    private static function serviceOf(PatientVisit $visit): string
    {
        return $visit->isMcu() ? 'MCU '.$visit->mcu_package_name : $visit->purpose->label();
    }
}
