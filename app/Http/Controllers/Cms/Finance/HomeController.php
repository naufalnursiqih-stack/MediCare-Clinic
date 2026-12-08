<?php

namespace App\Http\Controllers\Cms\Finance;

use App\Http\Controllers\Controller;
use App\Models\PatientVisit;
use App\Services\Billing\InvoiceBuilder;
use App\Services\Billing\RevenueReport;
use App\Services\Clinic\PatientBoard;
use App\Support\ApiSession;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda Finance Klinik: uang masuk hari ini, tagihan yang belum diterbitkan, piutang perusahaan,
 * invoice yang perlu ditagih, pembayaran terbaru, serta papan antrean & kontrol pasien (lihat saja).
 */
class HomeController extends Controller
{
    public function __invoke(ApiSession $session, InvoiceBuilder $invoices, RevenueReport $report, PatientBoard $board): Response
    {
        $paidToday = $report->patientPayments(today(), today());
        $unpaidToday = PatientVisit::query()->billedToPatient()->whereDate('visit_date', today())->whereNull('paid_at')->get();
        $pending = $invoices->pending(now()->format('Y-m'));
        $outstanding = ReceivableController::outstandingInvoices();
        $overdue = $outstanding->where('isOverdue', true);

        return Inertia::render('cms/finance/home', [
            'staffName' => $session->name('cms'),
            'stats' => [
                'paidToday' => (float) $paidToday->sum(fn (PatientVisit $visit) => $visit->totalPrice()),
                'paidTodayCount' => $paidToday->count(),
                'unpaidToday' => (float) $unpaidToday->sum(fn (PatientVisit $visit) => $visit->totalPrice()),
                'unpaidTodayCount' => $unpaidToday->count(),
                'pendingInvoices' => (float) $pending->sum('total'),
                'pendingCompanies' => $pending->count(),
                'outstanding' => (float) $outstanding->sum('total'),
                'outstandingCount' => $outstanding->count(),
                'overdue' => (float) $overdue->sum('total'),
                'overdueCount' => $overdue->count(),
            ],
            'dueInvoices' => $outstanding->sortBy('dueAt')->take(6)->values(),
            'recentPayments' => $report->patientPayments(today()->subDays(6), today())->take(8)->map(fn (PatientVisit $visit) => [
                'id' => $visit->id,
                'patientName' => $visit->patient_name,
                'service' => RevenueReport::serviceLabel($visit),
                'receiptNumber' => $visit->receipt_number,
                'paymentMethod' => $visit->payment_method?->label(),
                'total' => (float) $visit->totalPrice(),
                'paidAt' => $visit->paid_at->toIso8601String(),
            ])->values(),
            'board' => $board->toArray(),
        ]);
    }
}
