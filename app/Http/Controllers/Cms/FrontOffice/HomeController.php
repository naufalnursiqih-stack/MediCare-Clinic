<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\InvoiceStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Models\CompanyInvoice;
use App\Models\PatientVisit;
use App\Services\Clinic\PatientBoard;
use App\Support\ApiSession;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda Front Office: ringkasan, aksi cepat, tagihan yang perlu ditindaklanjuti,
 * serta papan antrean & kontrol pasien (bersama semua role).
 */
class HomeController extends Controller
{
    public function __invoke(ApiSession $session, PatientBoard $board): Response
    {
        $today = PatientVisit::query()->queuedToday()->latest('registered_at')->orderByDesc('queue_sequence')->get();

        $openInvoices = CompanyInvoice::query()->where('status', InvoiceStatus::Issued)->orderBy('due_at')->get();

        return Inertia::render('cms/front-office/home', [
            'board' => $board->toArray(),
            'staffName' => $session->name('cms'),
            'stats' => [
                'registered' => $today->count(),
                'mcu' => $today->where('purpose', VisitPurpose::Mcu)->count(),
                'general' => $today->whereIn('purpose', VisitPurpose::seenByGeneralDoctor())->count(),
                'waiting' => $today->where('status', VisitStatus::Waiting)->count(),
                'waitingVerification' => PatientVisit::query()
                    ->whereDate('visit_date', today())
                    ->where('status', VisitStatus::WaitingRegistration)
                    ->count(),
                'openInvoices' => $openInvoices->count(),
                'openInvoiceTotal' => (float) $openInvoices->sum('total'),
            ],
            'openInvoices' => $openInvoices->take(5)->map(fn (CompanyInvoice $invoice) => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'companyName' => $invoice->company_name,
                'total' => (float) $invoice->total,
                'dueAt' => $invoice->due_at->toDateString(),
                'isOverdue' => $invoice->isOverdue(),
            ])->values(),
        ]);
    }
}
