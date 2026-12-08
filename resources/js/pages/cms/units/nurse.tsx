import { Link, router } from '@inertiajs/react';
import { CheckCircle2, Clock, FileSearch, FlaskConical, Play } from 'lucide-react';

import { EmptyState, FlagBadge, QueueNumber, StatCard } from '@/components/cms/clinic-ui';
import PatientBoard, { type PatientBoardData } from '@/components/cms/patient-board';
import { Panel } from '@/components/cms/ui';
import { StationStatusBadge, UnitTabs } from '@/components/cms/unit-ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { durationSince } from '@/lib/clinic';
import { cn, formatLongDate, localDate } from '@/lib/utils';
import type { UnitWorkItem } from '@/types/units';

type NurseUnit = { code: string; label: string; short: string; unit: string; readByDoctor: boolean; active: number };

type NurseDashboardProps = {
    staffName: string | null;
    isPlaced: boolean;
    selectedUnit: string | null;
    units: NurseUnit[];
    stats: { waiting: number; inProgress: number; awaitingReading: number; done: number };
    items: UnitWorkItem[];
    board: PatientBoardData;
};

/** Dasbor Nakes Penunjang: antrean pasien hari ini di unit akunnya. */
export default function NurseDashboard({ staffName, isPlaced, selectedUnit, units, stats, items, board }: NurseDashboardProps) {
    const unitNames = units.map((unit) => unit.short).join(', ');
    const activeItems = items.filter((item) => item.status === 'WAITING' || item.status === 'IN_PROGRESS');
    const finishedItems = items.filter((item) => item.status === 'AWAITING_READING' || item.status === 'DONE');

    return (
        <CmsLayout title={`Halo, ${staffName ?? 'Nakes'}`} description={`Nakes Penunjang${unitNames ? ` · ${unitNames}` : ''} · ${formatLongDate(localDate())}`}>
            {!isPlaced ? (
                <Panel>
                    <EmptyState>Akun Anda belum punya unit (unitCode) atau unitnya belum punya dasbor. Hubungi Super User.</EmptyState>
                </Panel>
            ) : (
                <>
                    <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4 xl:grid-cols-4">
                        <StatCard icon={Clock} label="Menunggu" value={stats.waiting} hint="Belum dipanggil" />
                        <StatCard icon={FlaskConical} label="Sedang diperiksa" value={stats.inProgress} hint="Sudah dipanggil" />
                        <StatCard icon={FileSearch} label="Menunggu bacaan dokter" value={stats.awaitingReading} hint="Hasil sudah diunggah" />
                        <StatCard icon={CheckCircle2} label="Selesai hari ini" value={stats.done} hint="Hasil masuk ke Poli MCU" />
                    </div>

                    <UnitTabs baseUrl="/cms/unit/nakes" units={units} selected={selectedUnit} count={(code) => units.find((unit) => unit.code === code)?.active ?? 0} />

                    <div className="space-y-6">
                        <Panel title={`Antrean pemeriksaan (${activeItems.length})`}>
                            {activeItems.length === 0 ? <EmptyState>Tidak ada pasien yang menunggu di unit ini.</EmptyState> : <WorkList items={activeItems} />}
                        </Panel>

                        <Panel title={`Sudah dikerjakan hari ini (${finishedItems.length})`}>
                            {finishedItems.length === 0 ? <EmptyState>Belum ada hasil yang dikirim hari ini.</EmptyState> : <WorkList items={finishedItems} />}
                        </Panel>
                    </div>

                    <PatientBoard board={board} />
                </>
            )}
        </CmsLayout>
    );
}

function WorkList({ items }: { items: UnitWorkItem[] }) {
    return (
        <ul className="divide-y divide-slate-100">
            {items.map((item) => (
                <li key={item.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 py-3 text-sm">
                    <div className="flex min-w-0 basis-full items-start gap-3 sm:basis-0 sm:grow">
                        <QueueNumber value={item.visit.queueNumber} />
                        <div className="min-w-0 flex-1">
                            <p className="font-semibold break-words text-navy">{item.visit.patientName}</p>
                            <p className="text-xs text-slate-500">{[item.visit.companyName ?? 'Umum', item.visit.jobPosition].filter(Boolean).join(' · ')}</p>
                        </div>
                        <span className="shrink-0 rounded-full bg-primary-soft px-2.5 py-1 text-xs font-semibold text-primary">{item.short}</span>
                    </div>
                    <div className="flex w-full items-center justify-between gap-3 sm:w-auto">
                        <div className="text-xs sm:w-40">
                            <StationStatusBadge status={item.status} />
                            {item.status === 'IN_PROGRESS' && item.startedAt && <p className="mt-1 text-slate-500">sejak {durationSince(item.startedAt)} lalu</p>}
                            {item.status === 'DONE' && <div className="mt-1"><FlagBadge flag={item.flag} /></div>}
                        </div>
                        <ItemAction item={item} />
                    </div>
                </li>
            ))}
        </ul>
    );
}

function ItemAction({ item }: { item: UnitWorkItem }) {
    const href = `/cms/unit/nakes/${item.id}`;

    if (item.status === 'WAITING' && item.busyAt) {
        return (
            <span className="rounded-xl bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-700" title="Pasien sedang diperiksa di unit lain">
                Sedang di {item.busyAt}
            </span>
        );
    }

    if (item.status === 'WAITING') {
        return (
            <button type="button" onClick={() => router.post(`${href}/mulai`)} className={cn(buttonClass.primary, 'px-3 py-2')}>
                <Play size={14} />
                Panggil
            </button>
        );
    }

    return (
        <Link href={href} className={cn(item.status === 'IN_PROGRESS' ? buttonClass.primary : buttonClass.secondary, 'px-3 py-2')}>
            {item.status === 'IN_PROGRESS' ? 'Isi hasil' : 'Lihat'}
        </Link>
    );
}
