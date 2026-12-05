import { Link } from '@inertiajs/react';
import { Building2, ClipboardCheck, ListOrdered, MessageCircle, Printer, UsersRound, Wallet } from 'lucide-react';

import { EmptyState, ProgressBar, QueueNumber, StatCard, VisitStatusBadge } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatTime, whatsappLink } from '@/lib/clinic';
import { cn, formatCurrency, formatLongDate, localDate } from '@/lib/utils';
import type { Visit } from '@/types/clinic';

type FrontOfficeHomeProps = {
    staffName: string | null;
    stats: {
        registered: number;
        mcu: number;
        general: number;
        waiting: number;
        waitingVerification: number;
        batchArrived: number;
        batchTotal: number;
        openInvoices: number;
        openInvoiceTotal: number;
    };
    batches: { id: number; code: string; companyName: string; mcuType: string; pic: string | null; total: number; arrived: number }[];
    recentVisits: Visit[];
    controlReminders: { visitId: string; patientName: string; phone: string | null; poli: string; date: string }[];
    openInvoices: { id: number; number: string; companyName: string; total: number; dueAt: string; isOverdue: boolean }[];
};

const quickActions = [
    { href: '/cms/front-office/pendaftaran', title: 'Daftarkan pasien datang', hint: 'Cari NIK / nama → cetak slip antrean', icon: ClipboardCheck, primary: true },
    { href: '/cms/front-office/rombongan', title: 'Check-in rombongan', hint: 'Peserta dari daftar perusahaan', icon: UsersRound, primary: false },
    { href: '/cms/front-office/antrian', title: 'Antrian & cetak ulang slip', hint: 'Posisi pasien di tiap stasiun', icon: Printer, primary: false },
];

export default function FrontOfficeHome({ staffName, stats, batches, recentVisits, controlReminders, openInvoices }: FrontOfficeHomeProps) {
    return (
        <CmsLayout title={`Halo, ${staffName ?? 'Front Office'}`} description={`Front Office · ${formatLongDate(localDate())}`}>
            <div className="mb-6 grid gap-4 md:grid-cols-3">
                {quickActions.map(({ href, title, hint, icon: Icon, primary }) => (
                    <Link
                        key={href}
                        href={href}
                        className={cn(
                            'flex items-center gap-4 rounded-2xl border p-5 shadow-sm transition',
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

            <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard icon={ClipboardCheck} label="Terdaftar hari ini" value={stats.registered} hint={`${stats.mcu} MCU · ${stats.general} Pelayanan Umum`} />
                <StatCard icon={ListOrdered} label="Menunggu dipanggil" value={stats.waiting} hint={`${stats.waitingVerification} dari portal menunggu verifikasi`} />
                <StatCard icon={Building2} label="Peserta rombongan hadir" value={`${stats.batchArrived}/${stats.batchTotal}`} hint={`${batches.length} rombongan hari ini`} />
                <StatCard icon={Wallet} label="Invoice belum lunas" value={stats.openInvoices} hint={formatCurrency(stats.openInvoiceTotal)} />
            </div>

            <div className="grid gap-6 xl:grid-cols-[1.6fr_1fr]">
                <div className="space-y-6">
                    <Panel title="Rombongan hari ini" actions={<Link href="/cms/front-office/rombongan" className={buttonClass.secondary}>Semua</Link>}>
                        {batches.length === 0 ? (
                            <EmptyState>Tidak ada rombongan dijadwalkan hari ini.</EmptyState>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {batches.map((batch) => (
                                    <li key={batch.id} className="flex items-center gap-4 py-3">
                                        <div className="min-w-0 flex-1">
                                            <p className="font-semibold text-navy">{batch.companyName}</p>
                                            <p className="text-xs text-slate-500">
                                                {batch.code} · MCU {batch.mcuType}
                                                {batch.pic && ` · PIC ${batch.pic}`}
                                            </p>
                                            <ProgressBar value={batch.total ? (batch.arrived / batch.total) * 100 : 0} className="mt-2 max-w-xs" />
                                        </div>
                                        <p className="text-right text-sm font-bold text-navy">
                                            {batch.arrived}/{batch.total}
                                            <span className="block text-xs font-normal text-slate-500">hadir</span>
                                        </p>
                                        <Link href={`/cms/front-office/rombongan/${batch.id}`} className={buttonClass.primary}>
                                            Check-in
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    <Panel title="Pendaftaran terbaru" actions={<Link href="/cms/front-office/antrian" className={buttonClass.secondary}>Antrian</Link>}>
                        {recentVisits.length === 0 ? (
                            <EmptyState>Belum ada pendaftaran hari ini.</EmptyState>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {recentVisits.map((visit) => (
                                    <li key={visit.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
                                        <QueueNumber value={visit.queueNumber} purpose={visit.purpose} />
                                        <div className="min-w-0 flex-1">
                                            <p className="font-semibold text-navy">{visit.patient.name}</p>
                                            <p className="text-xs text-slate-500">{visit.patient.companyName ?? 'Umum'}</p>
                                        </div>
                                        <span className="text-xs text-slate-500">{visit.packageName ?? visit.destinationPoli}</span>
                                        <span className="text-xs text-slate-500">{formatTime(visit.registeredAt)}</span>
                                        <VisitStatusBadge status={visit.status} label={visit.statusLabel} />
                                        <Link href={`/cms/kunjungan/${visit.id}/slip`} className="rounded-lg p-2 text-slate-400 hover:bg-slate-50 hover:text-primary" aria-label="Cetak ulang slip">
                                            <Printer size={16} />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>

                <div className="space-y-6">
                    <Panel title="Pengingat kontrol besok">
                        <p className="-mt-2 mb-3 text-xs text-slate-500">Pesan WhatsApp disusun otomatis dari hasil resume MCU.</p>
                        {controlReminders.length === 0 ? (
                            <EmptyState>Tidak ada jadwal kontrol besok.</EmptyState>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {controlReminders.map((reminder) => {
                                    const link = whatsappLink(
                                        reminder.phone,
                                        `Yth. Bpk/Ibu ${reminder.patientName},\nMengingatkan jadwal kontrol Anda di ${reminder.poli}, Klinik Sagraha Husada, pada ${formatLongDate(reminder.date)} pukul 08.00–12.00.\nMohon membawa KTP & hasil MCU sebelumnya. Terima kasih.`,
                                    );

                                    return (
                                        <li key={reminder.visitId} className="flex items-center gap-3 py-3 text-sm">
                                            <div className="min-w-0 flex-1">
                                                <p className="font-semibold text-navy">{reminder.patientName}</p>
                                                <p className="text-xs text-slate-500">
                                                    {reminder.poli} · {reminder.phone ?? 'No. HP belum ada'}
                                                </p>
                                            </div>
                                            {link && (
                                                <a href={link} target="_blank" rel="noreferrer" className={buttonClass.secondary}>
                                                    <MessageCircle size={15} />
                                                    WA
                                                </a>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </Panel>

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
                </div>
            </div>
        </CmsLayout>
    );
}
