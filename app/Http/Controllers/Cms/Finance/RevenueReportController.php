<?php

namespace App\Http\Controllers\Cms\Finance;

use App\Http\Controllers\Controller;
use App\Services\Billing\RevenueReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan Pendapatan bulanan + unduhan CSV (bisa dibuka di Excel).
 */
class RevenueReportController extends Controller
{
    public function __construct(private readonly RevenueReport $report) {}

    public function index(Request $request): Response
    {
        return Inertia::render('cms/finance/reports', [
            'periods' => collect(range(0, 11))->map(fn (int $months) => now()->subMonthsNoOverflow($months)->format('Y-m')),
            'report' => $this->report->forPeriod($this->period($request)),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $report = $this->report->forPeriod($this->period($request));

        return response()->streamDownload(function () use ($report) {
            $output = fopen('php://output', 'w');
            // BOM agar Excel membaca UTF-8; pemisah titik koma sesuai Excel berbahasa Indonesia.
            fwrite($output, "\xEF\xBB\xBF");
            $write = fn (array $row) => fputcsv($output, $row, ';', '"', '');
            $summary = $report['summary'];

            $write(['Laporan Pendapatan Klinik Klinika Medika Utama', $report['period']]);
            $write([]);
            $write(['Ringkasan', 'Jumlah', 'Nominal']);
            $write(['Total pendapatan diterima', '', $summary['received']]);
            $write(['Pembayaran pasien (kasir)', $summary['patientCount'], $summary['patientPayments']]);
            $write(['Pelunasan invoice perusahaan', $summary['invoicePaidCount'], $summary['invoicePayments']]);
            $write(['Invoice diterbitkan', $summary['invoicesIssuedCount'], $summary['invoicesIssued']]);

            foreach ([['Per layanan', $report['byService']], ['Per cara bayar', $report['byMethod']]] as [$title, $rows]) {
                $write([]);
                $write([$title, 'Jumlah', 'Nominal']);
                foreach ($rows as $row) {
                    $write([$row['label'], $row['count'], $row['total']]);
                }
            }

            $write([]);
            $write(['Per perusahaan', 'Invoice terbit', 'Nominal terbit', 'Invoice lunas', 'Nominal lunas']);
            foreach ($report['byCompany'] as $row) {
                $write([$row['companyName'], $row['issuedCount'], $row['issued'], $row['paidCount'], $row['paid']]);
            }

            $write([]);
            $write(['Tanggal', 'Pembayaran pasien', 'Pelunasan invoice', 'Total']);
            foreach ($report['daily'] as $row) {
                $write([$row['date'], $row['patientPayments'], $row['invoicePayments'], $row['total']]);
            }

            fclose($output);
        }, "laporan-pendapatan-{$report['period']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function period(Request $request): string
    {
        $period = (string) $request->query('period', now()->format('Y-m'));

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) ? $period : now()->format('Y-m');
    }
}
