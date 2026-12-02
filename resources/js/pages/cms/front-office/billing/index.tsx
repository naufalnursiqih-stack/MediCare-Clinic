import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Eye, FileText, Wallet } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, Segmented, StatCard } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatPeriod } from '@/lib/clinic';
import { cn, formatCurrency, formatLongDate, localDate } from '@/lib/utils';

type PendingCompany = {
    companyId: number;
    companyName: string;
    participants: number;
    lines: { description: string; quantity: number; price: number }[];
    total: number;
};

type Invoice = {
    id: number;
    number: string;
    companyName: string;
    period: string;
    participants: number;
    total: number;
    issuedAt: string;
    dueAt: string;
    paidAt: string | null;
    status: 'ISSUED' | 'PAID' | 'OVERDUE';
};

type BillingProps = {
    period: string;
    periods: string[];
    pending: PendingCompany[];
    invoices: Invoice[];
};

const invoiceStatus: Record<Invoice['status'], { label: string; className: string }> = {
    ISSUED: { label: 'Terkirim', className: 'bg-sky-50 text-sky-700' },
    PAID: { label: 'Lunas', className: 'bg-emerald-50 text-emerald-700' },
    OVERDUE: { label: 'Jatuh tempo', className: 'bg-red-50 text-red-700' },
};

/** Billing perusahaan: rekap otomatis dari MCU yang selesai → terbitkan invoice → tandai lunas. */
export default function Billing({ period, periods, pending, invoices }: BillingProps) {
    const initialTab = new URLSearchParams(window.location.search).get('tab') === 'invoices' ? 'invoices' : 'pending';
    const [tab, setTab] = useState<'pending' | 'invoices'>(initialTab);
    const issueAll = useForm({ company_ids: pending.map((company) => company.companyId), period });

    const sum = (rows: Invoice[]) => rows.reduce((total, invoice) => total + invoice.total, 0);
    const unpaid = invoices.filter((invoice) => invoice.status !== 'PAID');
    const overdue = invoices.filter((invoice) => invoice.status === 'OVERDUE');

    return (
        <CmsLayout
            title="Billing Perusahaan"
            description="Tagihan direkap otomatis dari kunjungan MCU karyawan yang sudah selesai. Periksa, terbitkan invoice, lalu tandai lunas saat dibayar."
            actions={
                <select value={period} onChange={(event) => router.get('/cms/front-office/billing', { period: event.target.value })} className={inputClass(undefined, 'w-56')}>
                    {periods.map((value) => (
                        <option key={value} value={value}>
                            Periode: {formatPeriod(value)}
                        </option>
                    ))}
                </select>
            }
        >
            <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard icon={FileText} label="Belum ditagihkan" value={formatCurrency(pending.reduce((total, company) => total + company.total, 0))} hint={`${pending.length} perusahaan · ${formatPeriod(period)}`} />
                <StatCard icon={Wallet} label="Menunggu pembayaran" value={formatCurrency(sum(unpaid))} hint={`${unpaid.length} invoice`} />
                <StatCard icon={AlertTriangle} label="Jatuh tempo" value={formatCurrency(sum(overdue))} hint={`${overdue.length} invoice`} />
                <StatCard icon={CheckCircle2} label="Lunas" value={formatCurrency(sum(invoices.filter((invoice) => invoice.status === 'PAID')))} hint="100 invoice terakhir" />
            </div>

            <Panel>
                <div className="mb-4 flex flex-wrap items-center gap-3">
                    <Segmented
                        value={tab}
                        onChange={setTab}
                        options={[
                            { value: 'pending', label: `Belum ditagihkan (${pending.length})` },
                            { value: 'invoices', label: `Invoice terbit (${invoices.length})` },
                        ]}
                    />
                    {tab === 'pending' && pending.length > 0 && (
                        <button type="button" disabled={issueAll.processing} onClick={() => issueAll.post('/cms/front-office/billing')} className={cn(buttonClass.primary, 'ml-auto')}>
                            <FileText size={16} />
                            Terbitkan semua ({pending.length})
                        </button>
                    )}
                </div>

                {tab === 'pending' ? <PendingTable period={period} rows={pending} /> : <InvoiceTable rows={invoices} />}
            </Panel>
        </CmsLayout>
    );
}

function PendingTable({ period, rows }: { period: string; rows: PendingCompany[] }) {
    if (rows.length === 0) {
        return <EmptyState>Semua kunjungan MCU periode {formatPeriod(period)} sudah ditagihkan.</EmptyState>;
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[720px] text-left text-sm">
                <thead>
                    <tr className="border-b border-line text-xs tracking-wide text-slate-500 uppercase">
                        <th className="px-3 py-3">Perusahaan</th>
                        <th className="px-3 py-3 text-right">Peserta</th>
                        <th className="px-3 py-3">Rincian</th>
                        <th className="px-3 py-3 text-right">Total</th>
                        <th className="px-3 py-3" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {rows.map((company) => (
                        <tr key={company.companyId}>
                            <td className="px-3 py-3 font-semibold text-navy">{company.companyName}</td>
                            <td className="px-3 py-3 text-right">{company.participants}</td>
                            <td className="px-3 py-3 text-xs text-slate-500">{company.lines.map((line) => `${line.quantity}× ${line.description.replace(/^MCU /, '')}`).join(' · ')}</td>
                            <td className="px-3 py-3 text-right font-bold text-navy">{formatCurrency(company.total)}</td>
                            <td className="px-3 py-3 text-right">
                                <Link href={`/cms/front-office/billing/pratinjau/${company.companyId}?period=${period}`} className={buttonClass.secondary}>
                                    <Eye size={15} />
                                    Pratinjau
                                </Link>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function InvoiceTable({ rows }: { rows: Invoice[] }) {
    if (rows.length === 0) {
        return <EmptyState>Belum ada invoice yang diterbitkan.</EmptyState>;
    }

    function markPaid(invoice: Invoice) {
        const paidAt = window.prompt(`Tanggal pembayaran ${invoice.number} (YYYY-MM-DD):`, localDate());

        if (paidAt) {
            router.patch(`/cms/front-office/billing/${invoice.id}/lunas`, { paid_at: paidAt }, { preserveScroll: true });
        }
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[860px] text-left text-sm">
                <thead>
                    <tr className="border-b border-line text-xs tracking-wide text-slate-500 uppercase">
                        <th className="px-3 py-3">No. invoice</th>
                        <th className="px-3 py-3">Perusahaan</th>
                        <th className="px-3 py-3">Periode</th>
                        <th className="px-3 py-3 text-right">Total</th>
                        <th className="px-3 py-3">Jatuh tempo</th>
                        <th className="px-3 py-3">Status</th>
                        <th className="px-3 py-3" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {rows.map((invoice) => (
                        <tr key={invoice.id}>
                            <td className="px-3 py-3 font-mono text-xs">{invoice.number}</td>
                            <td className="px-3 py-3 font-semibold text-navy">{invoice.companyName}</td>
                            <td className="px-3 py-3">{formatPeriod(invoice.period)}</td>
                            <td className="px-3 py-3 text-right font-bold text-navy">{formatCurrency(invoice.total)}</td>
                            <td className="px-3 py-3">{formatLongDate(invoice.dueAt)}</td>
                            <td className="px-3 py-3">
                                <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', invoiceStatus[invoice.status].className)}>{invoiceStatus[invoice.status].label}</span>
                                {invoice.paidAt && <p className="mt-1 text-xs text-slate-500">{formatLongDate(invoice.paidAt)}</p>}
                            </td>
                            <td className="px-3 py-3">
                                <div className="flex justify-end gap-2">
                                    {invoice.status !== 'PAID' && (
                                        <button type="button" onClick={() => markPaid(invoice)} className={buttonClass.secondary}>
                                            Tandai lunas
                                        </button>
                                    )}
                                    <Link href={`/cms/front-office/billing/${invoice.id}`} className={buttonClass.secondary}>
                                        Lihat
                                    </Link>
                                </div>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
