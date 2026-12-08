import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Eye, FileText, Wallet } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, Segmented, StatCard } from '@/components/cms/clinic-ui';
import { DataTable, Panel } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import { useCanManageInvoices } from '@/hooks/use-staff-access';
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
    const canManageInvoices = useCanManageInvoices();

    const sum = (rows: Invoice[]) => rows.reduce((total, invoice) => total + invoice.total, 0);
    const unpaid = invoices.filter((invoice) => invoice.status !== 'PAID');
    const overdue = invoices.filter((invoice) => invoice.status === 'OVERDUE');

    return (
        <CmsLayout
            title="Billing Perusahaan"
            description={
                canManageInvoices
                    ? 'Tagihan direkap otomatis dari kunjungan MCU karyawan yang sudah selesai. Periksa, terbitkan invoice, lalu tandai lunas saat dibayar.'
                    : 'Tagihan direkap otomatis dari kunjungan MCU karyawan yang sudah selesai. Penerbitan invoice & pencatatan pelunasan dilakukan oleh Finance.'
            }
            actions={
                <select value={period} onChange={(event) => router.get('/cms/front-office/billing', { period: event.target.value })} className={inputClass(undefined, 'w-full sm:w-56')}>
                    {periods.map((value) => (
                        <option key={value} value={value}>
                            Periode: {formatPeriod(value)}
                        </option>
                    ))}
                </select>
            }
        >
            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4 xl:grid-cols-4">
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
                    {canManageInvoices && tab === 'pending' && pending.length > 0 && (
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
        <DataTable
            rows={rows}
            rowKey={(company) => company.companyId}
            columns={[
                { label: 'Perusahaan', render: (company) => <span className="font-semibold text-navy">{company.companyName}</span> },
                { label: 'Peserta', className: 'text-right', render: (company) => company.participants },
                {
                    label: 'Rincian',
                    render: (company) => (
                        <span className="text-xs text-slate-500">{company.lines.map((line) => `${line.quantity}× ${line.description.replace(/^MCU /, '')}`).join(' · ')}</span>
                    ),
                },
                { label: 'Total', className: 'text-right', render: (company) => <span className="font-bold text-navy">{formatCurrency(company.total)}</span> },
                {
                    label: '',
                    className: 'text-right',
                    render: (company) => (
                        <Link href={`/cms/front-office/billing/pratinjau/${company.companyId}?period=${period}`} className={buttonClass.secondary}>
                            <Eye size={15} />
                            Pratinjau
                        </Link>
                    ),
                },
            ]}
        />
    );
}

function InvoiceTable({ rows }: { rows: Invoice[] }) {
    if (rows.length === 0) {
        return <EmptyState>Belum ada invoice yang diterbitkan.</EmptyState>;
    }

    const canManageInvoices = useCanManageInvoices();

    function markPaid(invoice: Invoice) {
        const paidAt = window.prompt(`Tanggal pembayaran ${invoice.number} (YYYY-MM-DD):`, localDate());

        if (paidAt) {
            router.patch(`/cms/front-office/billing/${invoice.id}/lunas`, { paid_at: paidAt }, { preserveScroll: true });
        }
    }

    return (
        <DataTable
            rows={rows}
            rowKey={(invoice) => invoice.id}
            columns={[
                { label: 'No. invoice', render: (invoice) => <span className="font-mono text-xs">{invoice.number}</span> },
                { label: 'Perusahaan', render: (invoice) => <span className="font-semibold text-navy">{invoice.companyName}</span> },
                { label: 'Periode', render: (invoice) => formatPeriod(invoice.period) },
                { label: 'Total', className: 'text-right', render: (invoice) => <span className="font-bold text-navy">{formatCurrency(invoice.total)}</span> },
                { label: 'Jatuh tempo', render: (invoice) => formatLongDate(invoice.dueAt) },
                {
                    label: 'Status',
                    render: (invoice) => (
                        <>
                            <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', invoiceStatus[invoice.status].className)}>{invoiceStatus[invoice.status].label}</span>
                            {invoice.paidAt && <p className="mt-1 text-xs text-slate-500">{formatLongDate(invoice.paidAt)}</p>}
                        </>
                    ),
                },
                {
                    label: '',
                    render: (invoice) => (
                        <div className="flex justify-end gap-2">
                            {canManageInvoices && invoice.status !== 'PAID' && (
                                <button type="button" onClick={() => markPaid(invoice)} className={buttonClass.secondary}>
                                    Tandai lunas
                                </button>
                            )}
                            <Link href={`/cms/front-office/billing/${invoice.id}`} className={buttonClass.secondary}>
                                Lihat
                            </Link>
                        </div>
                    ),
                },
            ]}
        />
    );
}
