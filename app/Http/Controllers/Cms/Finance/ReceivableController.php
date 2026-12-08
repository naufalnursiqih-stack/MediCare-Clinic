<?php

namespace App\Http\Controllers\Cms\Finance;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\CompanyInvoice;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Piutang Perusahaan: invoice yang belum lunas, dikelompokkan per perusahaan dan umur piutang
 * (dihitung dari tanggal invoice terbit).
 */
class ReceivableController extends Controller
{
    /**
     * Kelompok umur piutang: kunci => [label, batas hari maksimal (null = tanpa batas)].
     *
     * @var array<string, array{0: string, 1: int|null}>
     */
    public const AGING_BUCKETS = [
        'current' => ['0–30 hari', 30],
        'days60' => ['31–60 hari', 60],
        'days90' => ['61–90 hari', 90],
        'over90' => ['> 90 hari', null],
    ];

    public function __invoke(): Response
    {
        $invoices = self::outstandingInvoices();

        return Inertia::render('cms/finance/receivables', [
            'aging' => collect(self::AGING_BUCKETS)->map(fn (array $bucket, string $key) => [
                'key' => $key,
                'label' => $bucket[0],
                'total' => (float) $invoices->where('aging', $key)->sum('total'),
                'count' => $invoices->where('aging', $key)->count(),
            ])->values(),
            'companies' => $invoices->groupBy('companyId')->map(fn (Collection $rows) => [
                'companyId' => $rows->first()['companyId'],
                'companyName' => $rows->first()['companyName'],
                'invoices' => $rows->count(),
                'total' => (float) $rows->sum('total'),
                'overdue' => (float) $rows->where('isOverdue', true)->sum('total'),
                'oldestDays' => (int) $rows->max('ageDays'),
            ])->sortByDesc('total')->values(),
            'invoices' => $invoices->values(),
        ]);
    }

    /**
     * Invoice yang belum lunas, terlama lebih dulu.
     *
     * @return Collection<int, array{id: int, number: string, companyId: int, companyName: string, period: string, participants: int, total: float, issuedAt: string, dueAt: string, ageDays: int, aging: string, isOverdue: bool}>
     */
    public static function outstandingInvoices(): Collection
    {
        return CompanyInvoice::query()
            ->where('status', InvoiceStatus::Issued)
            ->oldest('issued_at')
            ->oldest('id')
            ->get()
            ->map(function (CompanyInvoice $invoice) {
                $ageDays = (int) $invoice->issued_at->diffInDays(today());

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
                    'ageDays' => $ageDays,
                    'aging' => self::agingBucket($ageDays),
                    'isOverdue' => $invoice->isOverdue(),
                ];
            });
    }

    public static function agingBucket(int $ageDays): string
    {
        foreach (self::AGING_BUCKETS as $key => [, $maxDays]) {
            if ($maxDays === null || $ageDays <= $maxDays) {
                return $key;
            }
        }

        return 'over90';
    }
}
