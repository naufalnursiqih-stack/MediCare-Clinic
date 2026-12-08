<?php

namespace App\Services\Billing;

use App\Enums\VisitPurpose;
use App\Models\CompanyInvoice;
use App\Models\PatientVisit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan pendapatan satu bulan (basis kas): pembayaran pasien di kasir + pelunasan invoice perusahaan,
 * ditambah invoice yang diterbitkan pada bulan itu.
 */
class RevenueReport
{
    /**
     * @return array{
     *     period: string,
     *     summary: array{received: float, patientPayments: float, patientCount: int, invoicePayments: float, invoicePaidCount: int, invoicesIssued: float, invoicesIssuedCount: int},
     *     byService: array<int, array{label: string, count: int, total: float}>,
     *     byMethod: array<int, array{label: string, count: int, total: float}>,
     *     byCompany: array<int, array{companyName: string, issuedCount: int, issued: float, paidCount: int, paid: float}>,
     *     daily: array<int, array{date: string, patientPayments: float, invoicePayments: float, total: float}>
     * }
     */
    public function forPeriod(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfDay();
        $end = $start->copy()->endOfMonth();

        $payments = $this->patientPayments($start, $end);
        $paidInvoices = CompanyInvoice::query()->whereBetween('paid_at', [$start->toDateString(), $end->toDateString()])->get();
        $issuedInvoices = CompanyInvoice::query()->whereBetween('issued_at', [$start->toDateString(), $end->toDateString()])->get();

        $patientTotal = (float) $payments->sum(fn (PatientVisit $visit) => $visit->totalPrice());
        $invoiceTotal = (float) $paidInvoices->sum('total');

        return [
            'period' => $period,
            'summary' => [
                'received' => $patientTotal + $invoiceTotal,
                'patientPayments' => $patientTotal,
                'patientCount' => $payments->count(),
                'invoicePayments' => $invoiceTotal,
                'invoicePaidCount' => $paidInvoices->count(),
                'invoicesIssued' => (float) $issuedInvoices->sum('total'),
                'invoicesIssuedCount' => $issuedInvoices->count(),
            ],
            'byService' => $this->grouped($payments, fn (PatientVisit $visit) => self::serviceLabel($visit)),
            'byMethod' => $this->grouped($payments, fn (PatientVisit $visit) => $visit->payment_method?->label() ?? 'Tidak dicatat'),
            'byCompany' => $issuedInvoices->concat($paidInvoices)->unique('id')->groupBy('company_name')
                ->map(fn (Collection $invoices, string $companyName) => [
                    'companyName' => $companyName,
                    'issuedCount' => $issuedInvoices->where('company_name', $companyName)->count(),
                    'issued' => (float) $issuedInvoices->where('company_name', $companyName)->sum('total'),
                    'paidCount' => $paidInvoices->where('company_name', $companyName)->count(),
                    'paid' => (float) $paidInvoices->where('company_name', $companyName)->sum('total'),
                ])
                ->sortByDesc(fn (array $row) => $row['issued'] + $row['paid'])
                ->values()
                ->all(),
            'daily' => collect(range(1, $start->daysInMonth))
                ->map(function (int $day) use ($start, $payments, $paidInvoices) {
                    $date = $start->copy()->day($day)->toDateString();
                    $patient = (float) $payments->filter(fn (PatientVisit $visit) => $visit->paid_at->toDateString() === $date)->sum(fn (PatientVisit $visit) => $visit->totalPrice());
                    $invoice = (float) $paidInvoices->filter(fn (CompanyInvoice $invoice) => $invoice->paid_at?->toDateString() === $date)->sum('total');

                    return ['date' => $date, 'patientPayments' => $patient, 'invoicePayments' => $invoice, 'total' => $patient + $invoice];
                })
                ->filter(fn (array $row) => $row['total'] > 0)
                ->values()
                ->all(),
        ];
    }

    /**
     * Pembayaran pasien di kasir dalam rentang waktu.
     *
     * @return Collection<int, PatientVisit>
     */
    public function patientPayments(Carbon $from, Carbon $until): Collection
    {
        return PatientVisit::query()
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$from->copy()->startOfDay(), $until->copy()->endOfDay()])
            ->latest('paid_at')
            ->get();
    }

    public static function serviceLabel(PatientVisit $visit): string
    {
        return $visit->purpose === VisitPurpose::Mcu ? 'MCU perorangan' : $visit->purpose->label();
    }

    /**
     * @param  Collection<int, PatientVisit>  $payments
     * @param  callable(PatientVisit): string  $label
     * @return array<int, array{label: string, count: int, total: float}>
     */
    private function grouped(Collection $payments, callable $label): array
    {
        return $payments->groupBy($label)
            ->map(fn (Collection $visits, string $key) => [
                'label' => $key,
                'count' => $visits->count(),
                'total' => (float) $visits->sum(fn (PatientVisit $visit) => $visit->totalPrice()),
            ])
            ->sortByDesc('total')
            ->values()
            ->all();
    }
}
