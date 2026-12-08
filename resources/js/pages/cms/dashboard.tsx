import { Link } from '@inertiajs/react';
import { Activity, Building2, CheckCircle2, ClipboardCheck, ClipboardList, Download, ListOrdered, Package, Stethoscope, Users, type LucideIcon } from 'lucide-react';

import { StatCard } from '@/components/cms/clinic-ui';
import PatientBoard, { type PatientBoardData } from '@/components/cms/patient-board';
import { DetailList, Panel, StatusBadge } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass, roleLabels } from '@/lib/cms';
import { formatDateTime, formatLongDate, localDate } from '@/lib/utils';
import type { CmsUser } from '@/types/api';

type DashboardProps = {
    /** Data akun dari session (langsung tampil). */
    user: CmsUser;
    /** Data akun terbaru dari GET auth/cms/me (dimuat belakangan). */
    account?: CmsUser | null;
    health?: { service?: string; version?: string; phase?: string; database?: string; timestamp?: string } | null;
    stats?: Record<'patients' | 'companies' | 'mcuPackages' | 'examinations', number | null>;
    /** Ringkasan pasien hari ini dari semua layanan. */
    today: {
        stats: { registered: number; mcu: number; general: number; waiting: number; inProgress: number; done: number; waitingVerification: number };
    };
    board: PatientBoardData;
};

const statCards: { key: keyof NonNullable<DashboardProps['stats']>; label: string; href: string; icon: LucideIcon }[] = [
    { key: 'patients', label: 'Pasien', href: '/cms/patients', icon: Users },
    { key: 'companies', label: 'Perusahaan', href: '/cms/companies', icon: Building2 },
    { key: 'mcuPackages', label: 'Paket MCU', href: '/cms/mcu-packages', icon: Package },
    { key: 'examinations', label: 'Item Pemeriksaan', href: '/cms/examinations', icon: ClipboardList },
];

export default function Dashboard({ user: sessionUser, account, health, stats, today, board }: DashboardProps) {
    const user = account ?? sessionUser;

    return (
        <CmsLayout
            title="Dashboard"
            description={`Pasien hari ini & ringkasan data master · ${formatLongDate(localDate())}`}
            actions={
                <a href="/cms/openapi.yaml" className={buttonClass.secondary}>
                    <Download size={16} />
                    Unduh OpenAPI
                </a>
            }
        >
            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4 xl:grid-cols-4">
                <StatCard icon={ClipboardCheck} label="Pasien hari ini" value={today.stats.registered} hint={`${today.stats.mcu} MCU · ${today.stats.general} Pelayanan Umum`} />
                <StatCard icon={ListOrdered} label="Menunggu dipanggil" value={today.stats.waiting} hint={`${today.stats.waitingVerification} dari portal menunggu verifikasi`} />
                <StatCard icon={Stethoscope} label="Sedang diperiksa" value={today.stats.inProgress} hint="Di Poli MCU / stasiun / dokter" />
                <StatCard icon={CheckCircle2} label="Selesai" value={today.stats.done} hint="Kunjungan hari ini yang sudah tuntas" />
            </div>

            <p className="mb-3 text-[11px] font-bold tracking-[0.15em] text-slate-400 uppercase">Data master</p>
            <div className="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                {statCards.map(({ key, label, href, icon: Icon }) => (
                    <Link key={key} href={href} className="rounded-2xl border border-line bg-white p-4 shadow-sm transition hover:border-primary sm:p-5">
                        <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-primary-soft text-primary">
                            <Icon size={22} />
                        </div>
                        <p className="mt-4 text-sm text-slate-500">{label}</p>
                        {stats === undefined ? (
                            <div className="mt-1 h-8 w-16 animate-pulse rounded bg-slate-100" />
                        ) : (
                            <p className="mt-1 text-2xl font-bold text-navy">{stats[key] ?? '—'}</p>
                        )}
                    </Link>
                ))}
            </div>

            <div className="mt-4 grid gap-4 sm:mt-6 sm:gap-6 lg:grid-cols-2">
                <Panel title="Akun Petugas">
                    <DetailList
                        items={[
                            ['Nama', user.name],
                            ['Email', user.email],
                            ['Role', user.role ? roleLabels[user.role] : '-'],
                            ['Status', <StatusBadge key="status" value={user.status} />],
                            ['Login terakhir', formatDateTime(user.lastLoginAt)],
                        ]}
                    />
                </Panel>

                <Panel title="Status Backend" actions={<Activity size={18} className="text-accent" />}>
                    {health === undefined ? (
                        <div className="h-24 animate-pulse rounded-xl bg-slate-100" />
                    ) : health === null ? (
                        <p className="text-sm text-red-600">Backend tidak merespons health check.</p>
                    ) : (
                        <DetailList
                            items={[
                                ['Layanan', health.service],
                                ['Versi', [health.version, health.phase].filter(Boolean).join(' · ')],
                                ['Database', health.database],
                                ['Waktu server', formatDateTime(health.timestamp)],
                            ]}
                        />
                    )}
                </Panel>
            </div>

            <PatientBoard board={board} />
        </CmsLayout>
    );
}
