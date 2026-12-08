import { Link } from '@inertiajs/react';
import { ClipboardCheck, ListOrdered, Printer, Wallet } from 'lucide-react';

import { EmptyState, StatCard } from '@/components/cms/clinic-ui';
import PatientBoard, { type PatientBoardData } from '@/components/cms/patient-board';
import { Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { cn, formatCurrency, formatLongDate, localDate } from '@/lib/utils';

type FrontOfficeHomeProps = {
    staffName: string | null;
    stats: {
        registered: number;
        mcu: number;
        general: number;
        waiting: number;
        waitingVerification: number;
        openInvoices: number;
        openInvoiceTotal: number;
    };
    board: PatientBoardData;
    openInvoices: { id: number; number: string; companyName: string; total: number; dueAt: string; isOverdue: boolean }[];
};

const quickActions = [
    { href: '/cms/front-office/pendaftaran', title: 'Daftarkan pasien datang', hint: 'Cari NIK / nama → cetak slip antrean', icon: ClipboardCheck, primary: true },
    { href: '/cms/front-office/antrian', title: 'Antrian & cetak ulang slip', hint: 'Posisi pasien di tiap stasiun', icon: Printer, primary: false },
];

export default function FrontOfficeHome({ staffName, stats, board, openInvoices }: FrontOfficeHomeProps) {
    return (
        <CmsLayout title={`Halo, ${staffName ?? 'Front Office'}`} description={`Front Office · ${formatLongDate(localDate())}`}>
            <div className="mb-4 grid gap-2 sm:mb-6 sm:gap-4 md:grid-cols-2">
                {quickActions.map(({ href, title, hint, icon: Icon, primary }) => (
                    <Link
                        key={href}
                        href={href}
                        className={cn(
                            'flex items-center gap-3 rounded-xl border p-3 shadow-sm transition sm:gap-4 sm:rounded-2xl sm:p-5',
                            primary ? 'border-primary bg-primary text-white hover:bg-navy' : 'border-line bg-white hover:border-primary',
                        )}
                    >
                        <span className={cn('flex h-12 w-12 shrink-0 items-center justify-center rounded-xl', primary ? 'bg-white/15' : 'bg-primary-soft text-primary')}>
                            <Icon size={24} />
                        </span>
                        <span>
                            <span className={cn('block font-bold', primary ? 'text-white' : 'text-navy')}>{title}</span>
                            <span className={cn('block text-xs', primary ? 'text-blue-100' : 'text-slate-500')}>{hint}</span>
                        </span>
                    </Link>
                ))}
            </div>

            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:grid-cols-3 sm:gap-4 max-sm:[&>*:last-child]:col-span-2">
                <StatCard icon={ClipboardCheck} label="Terdaftar hari ini" value={stats.registered} hint={`${stats.mcu} MCU · ${stats.general} Pelayanan Umum`} />
                <StatCard icon={ListOrdered} label="Menunggu dipanggil" value={stats.waiting} hint={`${stats.waitingVerification} dari portal menunggu verifikasi`} />
                <StatCard icon={Wallet} label="Invoice belum lunas" value={stats.openInvoices} hint={formatCurrency(stats.openInvoiceTotal)} />
            </div>

            <Panel title="Tagihan perlu ditindaklanjuti" actions={<Link href="/cms/front-office/billing" className={buttonClass.secondary}>Billing</Link>}>
                {openInvoices.length === 0 ? (
                    <EmptyState>Semua invoice sudah lunas.</EmptyState>
                ) : (
                    <ul className="divide-y divide-slate-100">
                        {openInvoices.map((invoice) => (
                            <li key={invoice.id} className="flex items-center gap-3 py-3 text-sm">
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold text-navy">{invoice.companyName}</p>
                                    <p className="font-mono text-xs text-slate-500">{invoice.number}</p>
                                </div>
                                <div className="text-right">
                                    <p className="font-bold text-navy">{formatCurrency(invoice.total)}</p>
                                    <p className={cn('text-xs', invoice.isOverdue ? 'font-semibold text-red-600' : 'text-slate-500')}>
                                        {invoice.isOverdue ? 'Jatuh tempo' : `tempo ${formatLongDate(invoice.dueAt)}`}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>

            <PatientBoard board={board} />
        </CmsLayout>
    );
}
