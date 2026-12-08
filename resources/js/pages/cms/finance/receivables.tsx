import { Link, router } from '@inertiajs/react';
import { AlertTriangle, Landmark } from 'lucide-react';

import { EmptyState, StatCard } from '@/components/cms/clinic-ui';
import { DataTable, Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatPeriod } from '@/lib/clinic';
import { cn, formatCurrency, formatLongDate, localDate } from '@/lib/utils';

export type OutstandingInvoice = {
    id: number;
    number: string;
    companyId: number;
    companyName: string;
    period: string;
    participants: number;
    total: number;
    issuedAt: string;
    dueAt: string;
    ageDays: number;
    aging: 'current' | 'days60' | 'days90' | 'over90';
    isOverdue: boolean;
};

type ReceivablesProps = {
    aging: { key: OutstandingInvoice['aging']; label: string; total: number; count: number }[];
    companies: { companyId: number; companyName: string; invoices: number; total: number; overdue: number; oldestDays: number }[];
    invoices: OutstandingInvoice[];
};

const agingTone: Record<OutstandingInvoice['aging'], string> = {
    current: 'bg-emerald-50 text-emerald-700',
    days60: 'bg-amber-50 text-amber-700',
    days90: 'bg-orange-50 text-orange-700',
    over90: 'bg-red-50 text-red-700',
};

/** Catat pelunasan invoice perusahaan (tanggal bayar bisa mundur). */
export function markInvoicePaid(invoice: Pick<OutstandingInvoice, 'id' | 'number'>) {
    const paidAt = window.prompt(`Tanggal pembayaran ${invoice.number} (YYYY-MM-DD):`, localDate());

    if (paidAt) {
        router.patch(`/cms/front-office/billing/${invoice.id}/lunas`, { paid_at: paidAt }, { preserveScroll: true });
    }
}

/** Piutang Perusahaan: invoice belum lunas per perusahaan dan umur piutang. */
export default function Receivables({ aging, companies, invoices }: ReceivablesProps) {
    const total = invoices.reduce((sum, invoice) => sum + invoice.total, 0);
    const overdue = invoices.filter((invoice) => invoice.isOverdue);

    return (
        <CmsLayout title="Piutang Perusahaan" description="Invoice perusahaan yang belum lunas. Umur piutang dihitung dari tanggal invoice terbit; jatuh tempo 30 hari.">
            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4">
                <StatCard icon={Landmark} label="Total piutang" value={formatCurrency(total)} hint={`${invoices.length} invoice · ${companies.length} perusahaan`} />
                <StatCard icon={AlertTriangle} label="Lewat jatuh tempo" value={formatCurrency(overdue.reduce((sum, invoice) => sum + invoice.total, 0))} hint={`${overdue.length} invoice`} />
            </div>

            <Panel title="Umur piutang">
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {aging.map((bucket) => (
                        <div key={bucket.key} className="rounded-xl border border-line p-4">
                            <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', agingTone[bucket.key])}>{bucket.label}</span>
                            <p className="mt-3 text-lg font-bold text-navy">{formatCurrency(bucket.total)}</p>
                            <p className="text-xs text-slate-500">{bucket.count} invoice</p>
                        </div>
                    ))}
                </div>
            </Panel>

            <div className="mt-6">
                <Panel title="Per perusahaan">
                    {companies.length === 0 ? (
                        <EmptyState>Tidak ada piutang. Semua invoice sudah lunas.</EmptyState>
                    ) : (
                        <DataTable
                            rows={companies}
                            rowKey={(row) => row.companyId}
                            columns={[
                                { label: 'Perusahaan', render: (row) => <span className="font-semibold text-navy">{row.companyName}</span> },
                                { label: 'Invoice', className: 'text-right', render: (row) => row.invoices },
                                { label: 'Belum lunas', className: 'text-right', render: (row) => <span className="font-bold text-navy">{formatCurrency(row.total)}</span> },
                                { label: 'Lewat tempo', className: 'text-right', render: (row) => <span className={row.overdue > 0 ? 'font-semibold text-red-600' : 'text-slate-400'}>{formatCurrency(row.overdue)}</span> },
                                { label: 'Tertua', className: 'text-right', render: (row) => `${row.oldestDays} hari` },
                            ]}
                        />
                    )}
                </Panel>
            </div>

            <div className="mt-6">
                <Panel title="Daftar invoice belum lunas">
                    {invoices.length === 0 ? (
                        <EmptyState>Tidak ada invoice yang belum lunas.</EmptyState>
                    ) : (
                        <DataTable
                            rows={invoices}
                            rowKey={(invoice) => invoice.id}
                            columns={[
                                { label: 'No. invoice', render: (invoice) => <span className="font-mono text-xs">{invoice.number}</span> },
                                { label: 'Perusahaan', render: (invoice) => <><p className="font-semibold text-navy">{invoice.companyName}</p><p className="text-xs text-slate-500">{formatPeriod(invoice.period)} · {invoice.participants} peserta</p></> },
                                { label: 'Total', className: 'text-right', render: (invoice) => <span className="font-bold text-navy">{formatCurrency(invoice.total)}</span> },
                                {
                                    label: 'Umur',
                                    render: (invoice) => (
                                        <>
                                            <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', agingTone[invoice.aging])}>{invoice.ageDays} hari</span>
                                            <p className={cn('mt-1 text-xs', invoice.isOverdue ? 'font-semibold text-red-600' : 'text-slate-500')}>
                                                {invoice.isOverdue ? 'Lewat tempo ' : 'Tempo '}
                                                {formatLongDate(invoice.dueAt)}
                                            </p>
                                        </>
                                    ),
                                },
                                {
                                    label: '',
                                    render: (invoice) => (
                                        <div className="flex justify-end gap-2">
                                            <button type="button" onClick={() => markInvoicePaid(invoice)} className={buttonClass.secondary}>
                                                Tandai lunas
                                            </button>
                                            <Link href={`/cms/front-office/billing/${invoice.id}`} className={buttonClass.secondary}>
                                                Lihat
                                            </Link>
                                        </div>
                                    ),
                                },
                            ]}
                        />
                    )}
                </Panel>
            </div>
        </CmsLayout>
    );
}
