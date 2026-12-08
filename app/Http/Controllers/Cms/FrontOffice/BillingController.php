<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\CompanyInvoice;
use App\Services\Billing\InvoiceBuilder;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
                'number' => CompanyInvoice::nextNumber(),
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

        foreach ($data['company_ids'] as $companyId) {
            $this->invoices->issue((int) $companyId, $data['period'], $session->name('cms'));
        }

        Inertia::flash('success', count($data['company_ids']).' invoice diterbitkan.');

        return to_route('cms.front-office.billing.index', ['period' => $data['period'], 'tab' => 'invoices']);
    }

    public function show(CompanyInvoice $invoice): Response
    {
        return Inertia::render('cms/front-office/billing/invoice', [
            'invoice' => [...$this->present($invoice), 'lines' => $invoice->lines, 'items' => InvoiceBuilder::items($invoice->visits()->get())],
            'isPreview' => false,
        ]);
    }

    public function markPaid(Request $request, CompanyInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['paid_at' => ['required', 'date', 'before_or_equal:today']]);

        $invoice->update(['status' => InvoiceStatus::Paid, 'paid_at' => $data['paid_at']]);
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
