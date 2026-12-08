import { router } from '@inertiajs/react';
import { Banknote, Building2, Download, FileText, Wallet } from 'lucide-react';

import { EmptyState, StatCard } from '@/components/cms/clinic-ui';
import { DataTable, Panel } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatPeriod } from '@/lib/clinic';
import { formatCurrency, formatLongDate } from '@/lib/utils';

type GroupRow = { label: string; count: number; total: number };

type ReportsProps = {
    periods: string[];
    report: {
        period: string;
        summary: { received: number; patientPayments: number; patientCount: number; invoicePayments: number; invoicePaidCount: number; invoicesIssued: number; invoicesIssuedCount: number };
        byService: GroupRow[];
        byMethod: GroupRow[];
        byCompany: { companyName: string; issuedCount: number; issued: number; paidCount: number; paid: number }[];
        daily: { date: string; patientPayments: number; invoicePayments: number; total: number }[];
    };
};

/** Laporan Pendapatan bulanan (uang yang diterima) + unduhan CSV untuk Excel. */
export default function Reports({ periods, report }: ReportsProps) {
    const { summary } = report;

    return (
        <CmsLayout
            title="Laporan Pendapatan"
            description={`Pendapatan yang diterima pada ${formatPeriod(report.period)}: pembayaran pasien di kasir dan pelunasan invoice perusahaan.`}
            actions={
                <div className="flex w-full flex-wrap gap-2 sm:w-auto">
                    <select value={report.period} onChange={(event) => router.get('/cms/finance/laporan', { period: event.target.value })} className={inputClass(undefined, 'w-full sm:w-56')} aria-label="Periode">
                        {periods.map((value) => (
                            <option key={value} value={value}>
                                Periode: {formatPeriod(value)}
                            </option>
                        ))}
                    </select>
                    <a href={`/cms/finance/laporan/unduh?period=${report.period}`} className={buttonClass.secondary}>
                        <Download size={16} />
                        Unduh CSV (Excel)
                    </a>
                </div>
            }
        >
            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4 xl:grid-cols-4">
                <StatCard icon={Banknote} label="Total diterima" value={formatCurrency(summary.received)} hint={formatPeriod(report.period)} />
                <StatCard icon={Wallet} label="Pembayaran pasien" value={formatCurrency(summary.patientPayments)} hint={`${summary.patientCount} kwitansi`} />
                <StatCard icon={Building2} label="Pelunasan invoice" value={formatCurrency(summary.invoicePayments)} hint={`${summary.invoicePaidCount} invoice`} />
                <StatCard icon={FileText} label="Invoice diterbitkan" value={formatCurrency(summary.invoicesIssued)} hint={`${summary.invoicesIssuedCount} invoice (piutang baru)`} />
            </div>

            <div className="grid gap-4 sm:gap-6 lg:grid-cols-2">
                <GroupPanel title="Pembayaran pasien per layanan" rows={report.byService} />
                <GroupPanel title="Pembayaran pasien per cara bayar" rows={report.byMethod} />
            </div>

            <div className="mt-6">
                <Panel title="Per perusahaan">
                    {report.byCompany.length === 0 ? (
                        <EmptyState>Tidak ada invoice yang terbit atau lunas pada periode ini.</EmptyState>
                    ) : (
                        <DataTable
                            rows={report.byCompany}
                            rowKey={(row) => row.companyName}
                            columns={[
                                { label: 'Perusahaan', render: (row) => <span className="font-semibold text-navy">{row.companyName}</span> },
                                { label: 'Invoice terbit', className: 'text-right', render: (row) => <>{formatCurrency(row.issued)}<p className="text-xs text-slate-500">{row.issuedCount} invoice</p></> },
                                { label: 'Pelunasan diterima', className: 'text-right', render: (row) => <><span className="font-bold text-navy">{formatCurrency(row.paid)}</span><p className="text-xs text-slate-500">{row.paidCount} invoice</p></> },
                            ]}
                        />
                    )}
                </Panel>
            </div>

            <div className="mt-6">
                <Panel title="Per hari">
                    {report.daily.length === 0 ? (
                        <EmptyState>Belum ada pemasukan pada periode ini.</EmptyState>
                    ) : (
                        <DataTable
                            rows={report.daily}
                            rowKey={(row) => row.date}
                            columns={[
                                { label: 'Tanggal', render: (row) => <span className="font-semibold text-navy">{formatLongDate(row.date)}</span> },
                                { label: 'Pembayaran pasien', className: 'text-right', render: (row) => formatCurrency(row.patientPayments) },
                                { label: 'Pelunasan invoice', className: 'text-right', render: (row) => formatCurrency(row.invoicePayments) },
                                { label: 'Total', className: 'text-right', render: (row) => <span className="font-bold text-navy">{formatCurrency(row.total)}</span> },
                            ]}
                        />
                    )}
                </Panel>
            </div>
        </CmsLayout>
    );
}

function GroupPanel({ title, rows }: { title: string; rows: GroupRow[] }) {
    const total = rows.reduce((sum, row) => sum + row.total, 0);

    return (
        <Panel title={title}>
            {rows.length === 0 ? (
                <EmptyState>Belum ada pembayaran pasien.</EmptyState>
            ) : (
                <ul className="space-y-3">
                    {rows.map((row) => (
                        <li key={row.label} className="text-sm">
                            <div className="flex items-baseline justify-between gap-3">
                                <span className="font-semibold text-slate-700">
                                    {row.label} <span className="text-xs font-normal text-slate-500">· {row.count}×</span>
                                </span>
                                <span className="font-bold text-navy">{formatCurrency(row.total)}</span>
                            </div>
                            <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100">
                                <div className="h-full rounded-full bg-primary" style={{ width: `${total > 0 ? Math.round((row.total / total) * 100) : 0}%` }} />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}
