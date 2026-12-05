<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\InvoiceStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\CompanyInvoice;
use App\Models\FitToWorkResult;
use App\Models\McuBatch;
use App\Models\PatientVisit;
use App\Support\ApiSession;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda Front Office: ringkasan hari ini, rombongan, pendaftaran terbaru,
 * pengingat kontrol, dan tagihan yang perlu ditindaklanjuti.
 */
class HomeController extends Controller
{
    public function __invoke(ApiSession $session): Response
    {
        $today = PatientVisit::query()->queuedToday()->get();

        $batches = McuBatch::query()
            ->whereDate('scheduled_date', today())
            ->withCount(['participants', 'participants as arrived_count' => fn ($query) => $query->whereNotNull('arrived_at')])
            ->get()
            ->map(fn (McuBatch $batch) => [
                'id' => $batch->id,
                'code' => $batch->code,
                'companyName' => $batch->company_name,
                'mcuType' => $batch->mcu_type->label(),
                'pic' => $batch->pic,
                'total' => $batch->participants_count,
                'arrived' => $batch->arrived_count,
            ]);

        $openInvoices = CompanyInvoice::query()->where('status', InvoiceStatus::Issued)->orderBy('due_at')->get();

        return Inertia::render('cms/front-office/home', [
            'staffName' => $session->name('cms'),
            'stats' => [
                'registered' => $today->count(),
                'mcu' => $today->where('purpose', VisitPurpose::Mcu)->count(),
                'general' => $today->where('purpose', VisitPurpose::General)->count(),
                'waiting' => $today->where('status', VisitStatus::Waiting)->count(),
                'waitingVerification' => PatientVisit::query()
                    ->whereDate('visit_date', today())
                    ->where('status', VisitStatus::WaitingRegistration)
                    ->count(),
                'batchArrived' => $batches->sum('arrived'),
                'batchTotal' => $batches->sum('total'),
                'openInvoices' => $openInvoices->count(),
                'openInvoiceTotal' => (float) $openInvoices->sum('total'),
            ],
            'batches' => $batches,
            'recentVisits' => VisitResource::collection(
                PatientVisit::query()->queuedToday()->latest('registered_at')->limit(6)->get(),
            ),
            'controlReminders' => FitToWorkResult::query()
                ->with('visit')
                ->whereDate('follow_up_date', today()->addDay())
                ->get()
                ->map(fn (FitToWorkResult $result) => [
                    'visitId' => $result->patient_visit_id,
                    'patientName' => $result->visit->patient_name,
                    'phone' => $result->visit->phone,
                    'poli' => $result->follow_up_poli,
                    'date' => $result->follow_up_date->toDateString(),
                ]),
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
