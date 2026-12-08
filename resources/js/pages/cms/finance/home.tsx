import { Link } from '@inertiajs/react';
import { AlertTriangle, BarChart3, FileText, Landmark, Receipt, Tags, Wallet } from 'lucide-react';

import { EmptyState, StatCard } from '@/components/cms/clinic-ui';
import PatientBoard, { type PatientBoardData } from '@/components/cms/patient-board';
import { Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { cn, formatCurrency, formatDateTime, formatLongDate, localDate } from '@/lib/utils';

import { markInvoicePaid, type OutstandingInvoice } from './receivables';

type FinanceHomeProps = {
    staffName: string | null;
    stats: {
        paidToday: number;
        paidTodayCount: number;
        unpaidToday: number;
        unpaidTodayCount: number;
        pendingInvoices: number;
        pendingCompanies: number;
        outstanding: number;
        outstandingCount: number;
        overdue: number;
        overdueCount: number;
    };
    dueInvoices: OutstandingInvoice[];
    recentPayments: { id: string; patientName: string | null; service: string; receiptNumber: string | null; paymentMethod: string | null; total: number; paidAt: string }[];
    board: PatientBoardData;
};

const quickActions = [
    { href: '/cms/front-office/billing', title: 'Billing Perusahaan', hint: 'Terbitkan invoice & catat pelunasan', icon: FileText },
    { href: '/cms/finance/piutang', title: 'Piutang Perusahaan', hint: 'Invoice belum lunas & umur piutang', icon: Landmark },
    { href: '/cms/finance/laporan', title: 'Laporan Pendapatan', hint: 'Rekap bulanan & unduh CSV', icon: BarChart3 },
    { href: '/cms/finance/harga', title: 'Harga & Tarif', hint: 'Ubah harga paket, kontrak, konsultasi', icon: Tags },
];

/** Beranda Finance Klinik: uang masuk, tagihan, piutang, lalu papan pasien (lihat saja). */
export default function FinanceHome({ staffName, stats, dueInvoices, recentPayments, board }: FinanceHomeProps) {
    return (
        <CmsLayout title={`Halo, ${staffName ?? 'Finance'}`} description={`Finance Klinik · ${formatLongDate(localDate())}`}>
            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4 xl:grid-cols-4">
                <StatCard icon={Wallet} label="Diterima hari ini" value={formatCurrency(stats.paidToday)} hint={`${stats.paidTodayCount} kwitansi · ${stats.unpaidTodayCount} pasien belum bayar (${formatCurrency(stats.unpaidToday)})`} />
                <StatCard icon={FileText} label="Belum ditagihkan" value={formatCurrency(stats.pendingInvoices)} hint={`${stats.pendingCompanies} perusahaan bulan ini`} />
                <StatCard icon={Landmark} label="Piutang belum lunas" value={formatCurrency(stats.outstanding)} hint={`${stats.outstandingCount} invoice`} />
                <StatCard icon={AlertTriangle} label="Lewat jatuh tempo" value={formatCurrency(stats.overdue)} hint={`${stats.overdueCount} invoice`} />
            </div>

            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4 xl:grid-cols-4">
                {quickActions.map(({ href, title, hint, icon: Icon }) => (
                    <Link key={href} href={href} className="flex items-center gap-3 rounded-2xl border border-line bg-white p-4 shadow-sm transition hover:border-primary">
                        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-primary">
                            <Icon size={20} />
                        </span>
                        <span className="min-w-0">
                            <span className="block text-sm font-bold text-navy">{title}</span>
                            <span className="block text-xs text-slate-500">{hint}</span>
                        </span>
                    </Link>
                ))}
            </div>

            <div className="grid gap-4 sm:gap-6 lg:grid-cols-2">
                <Panel title="Invoice perlu ditagih" actions={<Link href="/cms/finance/piutang" className={buttonClass.secondary}>Piutang</Link>}>
                    {dueInvoices.length === 0 ? (
                        <EmptyState>Semua invoice sudah lunas.</EmptyState>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {dueInvoices.map((invoice) => (
                                <li key={invoice.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
                                    <div className="min-w-0 flex-1">
                                        <p className="font-semibold text-navy">{invoice.companyName}</p>
                                        <p className="font-mono text-xs text-slate-500">{invoice.number}</p>
                                    </div>
                                    <div className="text-right">
                                        <p className="font-bold text-navy">{formatCurrency(invoice.total)}</p>
                                        <p className={cn('text-xs', invoice.isOverdue ? 'font-semibold text-red-600' : 'text-slate-500')}>
                                            {invoice.isOverdue ? 'Lewat tempo ' : 'Tempo '}
                                            {formatLongDate(invoice.dueAt)}
                                        </p>
                                    </div>
                                    <button type="button" onClick={() => markInvoicePaid(invoice)} className={cn(buttonClass.secondary, 'px-3! py-1.5! text-xs!')}>
                                        Tandai lunas
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>

                <Panel title="Pembayaran pasien terbaru" actions={<Link href="/cms/front-office/billing/pasien" className={buttonClass.secondary}>Billing Pasien</Link>}>
                    {recentPayments.length === 0 ? (
                        <EmptyState>Belum ada pembayaran pasien dalam 7 hari terakhir.</EmptyState>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {recentPayments.map((payment) => (
                                <li key={payment.id} className="flex items-center gap-3 py-3 text-sm">
                                    <Receipt size={18} className="shrink-0 text-slate-400" />
                                    <div className="min-w-0 flex-1">
                                        <p className="font-semibold text-navy">{payment.patientName ?? '-'}</p>
                                        <p className="text-xs text-slate-500">
                                            {payment.service} · {payment.paymentMethod ?? '-'} · {formatDateTime(payment.paidAt)}
                                        </p>
                                    </div>
                                    <Link href={`/cms/front-office/billing/pasien/${payment.id}/kwitansi`} className="text-right">
                                        <p className="font-bold text-navy">{formatCurrency(payment.total)}</p>
                                        <p className="font-mono text-xs text-primary">{payment.receiptNumber}</p>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>

            <PatientBoard board={board} />
        </CmsLayout>
    );
}
