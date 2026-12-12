<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\CompanyInvoice;
use App\Services\Billing\InvoiceBuilder;
use App\Services\Clinic\DataCleanup;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Billing perusahaan (corporate invoice): rekap otomatis → terbitkan → tandai lunas.
 */
class BillingController extends Controller
{
    public function __construct(private readonly InvoiceBuilder $invoices) {}

    public function index(Request $request): Response
    {
        $period = $this->period($request);

        $invoices = CompanyInvoice::query()->latest('issued_at')->latest('id')->limit(100)->get();

        return Inertia::render('cms/front-office/billing/index', [
            'period' => $period,
            'periods' => collect(range(0, 5))->map(fn (int $months) => now()->subMonthsNoOverflow($months)->format('Y-m')),
            'pending' => $this->invoices->pending($period),
            'invoices' => $invoices->map(fn (CompanyInvoice $invoice) => $this->present($invoice)),
        ]);
    }

    /**
     * Pratinjau invoice sebelum diterbitkan.
     */
    public function preview(Request $request, int $company): Response
    {
        $period = $this->period($request);
        $summary = $this->invoices->pending($period)->firstWhere('companyId', $company);

        abort_if($summary === null, 404, 'Tidak ada tagihan tertunda untuk perusahaan ini pada periode tersebut.');

        return Inertia::render('cms/front-office/billing/invoice', [
            'invoice' => [
                // Nomor baru diberikan saat diterbitkan, agar nomor di pratinjau tidak pernah berbeda dengan nomor final.
                'number' => null,
                'companyId' => $company,
                'companyName' => $summary['companyName'],
                'period' => $period,
                'lines' => $summary['lines'],
                'items' => $summary['items'],
                'participants' => $summary['participants'],
                'total' => $summary['total'],
                'issuedAt' => today()->toDateString(),
                'dueAt' => today()->addDays(30)->toDateString(),
                'status' => null,
            ],
            'isPreview' => true,
        ]);
    }

    public function store(Request $request, ApiSession $session): RedirectResponse
    {
        $data = $request->validate([
            'company_ids' => ['required', 'array', 'min:1'],
            'company_ids.*' => ['integer'],
            'period' => ['required', 'date_format:Y-m'],
        ]);

        // Diproses per perusahaan: kegagalan satu perusahaan tidak membatalkan perusahaan lain,
        // lalu hasilnya dilaporkan per perusahaan.
        $issued = [];
        $failed = [];

        foreach (array_unique(array_map('intval', $data['company_ids'])) as $companyId) {
            try {
                $issued[] = $this->invoices->issue($companyId, $data['period'], $session->name('cms'))->number;
            } catch (ValidationException $exception) {
                $failed[] = ($this->invoices->companyName($companyId, $data['period']) ?? "Perusahaan #{$companyId}").': '.collect($exception->errors())->flatten()->first();
            }
        }

        if ($issued !== []) {
            Inertia::flash('success', count($issued).' invoice diterbitkan: '.implode(', ', $issued).'.');
        }

        if ($failed !== []) {
            Inertia::flash('error', count($failed).' gagal diterbitkan — '.implode('; ', $failed));
        }

        return to_route('cms.front-office.billing.index', ['period' => $data['period'], 'tab' => 'invoices']);
    }

    public function show(CompanyInvoice $invoice): Response
    {
        return Inertia::render('cms/front-office/billing/invoice', [
            'invoice' => [...$this->present($invoice), 'lines' => $invoice->lines, 'items' => InvoiceBuilder::items($invoice->visits()->get())],
            'isPreview' => false,
        ]);
    }

    /**
     * Batalkan invoice yang belum lunas (mis. salah terbit / data uji): kunjungannya kembali bisa ditagihkan.
     * Invoice yang sudah lunas tidak bisa dibatalkan.
     */
    public function destroy(CompanyInvoice $invoice, DataCleanup $cleanup): RedirectResponse
    {
        try {
            $released = $cleanup->cancelInvoice($invoice);
        } catch (ValidationException $exception) {
            Inertia::flash('error', $exception->validator->errors()->first());

            return to_route('cms.front-office.billing.show', $invoice);
        }

        Inertia::flash('success', "Invoice {$invoice->number} dibatalkan. {$released} kunjungan kembali bisa ditagihkan.");

        return to_route('cms.front-office.billing.index');
    }

    public function markPaid(Request $request, CompanyInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'paid_at' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$invoice->issued_at->toDateString()],
        ], [
            'paid_at.after_or_equal' => 'Tanggal bayar tidak boleh sebelum tanggal invoice terbit.',
        ]);

        DB::transaction(function () use ($invoice, $data) {
            $locked = CompanyInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status === InvoiceStatus::Paid) {
                throw ValidationException::withMessages(['paid_at' => "Invoice {$locked->number} sudah tercatat lunas."]);
            }

            $locked->update(['status' => InvoiceStatus::Paid, 'paid_at' => $data['paid_at']]);
        });

        Inertia::flash('success', "Pembayaran {$invoice->number} dicatat.");

        return back();
    }

    private function period(Request $request): string
    {
        $period = (string) $request->query('period', now()->format('Y-m'));

        return preg_match('/^\d{4}-\d{2}$/', $period) ? $period : now()->format('Y-m');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CompanyInvoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'companyId' => $invoice->company_id,
            'companyName' => $invoice->company_name,
            'period' => $invoice->period,
            'participants' => $invoice->participants_count,
            'total' => (float) $invoice->total,
            'issuedAt' => $invoice->issued_at->toDateString(),
            'dueAt' => $invoice->due_at->toDateString(),
            'paidAt' => $invoice->paid_at?->toDateString(),
            'status' => $invoice->isOverdue() ? 'OVERDUE' : $invoice->status->value,
        ];
    }
}
