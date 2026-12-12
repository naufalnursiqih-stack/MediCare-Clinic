import { Link, router } from '@inertiajs/react';
import { AlertTriangle, BellRing, CheckCircle2, Clock, FileSearch, FlaskConical, Megaphone, Play, SkipForward, Star, TestTube } from 'lucide-react';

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
    /** Rekomendasi antrean dinamis: id stasiun yang sebaiknya dipanggil berikutnya per unit. */
    recommended: Record<string, number | null>;
    reserveMinutes: number;
};

/** Dasbor Nakes Penunjang: antrean pasien hari ini di unit akunnya. */
export default function NurseDashboard({ staffName, isPlaced, selectedUnit, units, stats, items, board, recommended, reserveMinutes }: NurseDashboardProps) {
    const unitNames = units.map((unit) => unit.short).join(', ');
    const activeItems = items.filter((item) => item.status === 'WAITING' || item.status === 'CALLED' || item.status === 'IN_PROGRESS');
    const finishedItems = items.filter((item) => item.status === 'AWAITING_READING' || item.status === 'DONE' || item.status === 'NOT_PERFORMED');
    // Laboratorium: sampel sudah diambil, hasil belum diinput analis.
    const sampleItems = items.filter((item) => item.status === 'SAMPLE_TAKEN');
    const recommendedIds = Object.values(recommended).filter((id): id is number => id !== null);
    const callableUnits = units.filter((unit) => selectedUnit === null || unit.code === selectedUnit);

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
                        <StatCard icon={FlaskConical} label="Dipanggil / diperiksa" value={stats.inProgress} hint="Sedang ditangani" />
                        <StatCard icon={FileSearch} label="Menunggu bacaan dokter" value={stats.awaitingReading} hint="Hasil sudah diunggah" />
                        <StatCard icon={CheckCircle2} label="Selesai hari ini" value={stats.done} hint="Hasil masuk ke Poli MCU" />
                    </div>

                    <UnitTabs baseUrl="/cms/unit/nakes" units={units} selected={selectedUnit} count={(code) => units.find((unit) => unit.code === code)?.active ?? 0} />

                    <div className="space-y-6">
                        <div className="flex flex-wrap items-center gap-2 rounded-2xl border border-primary/20 bg-primary-soft/40 p-3 text-sm">
                            <Megaphone size={16} className="text-primary" />
                            <span className="mr-auto text-slate-600">
                                Sistem merekomendasikan pasien yang sedang tidak di unit lain, mendahulukan yang datang lebih awal. Panggilan dicadangkan {reserveMinutes} menit.
                            </span>
                            {callableUnits.map((unit) => (
                                <button
                                    key={unit.code}
                                    type="button"
                                    disabled={!recommended[unit.code]}
                                    onClick={() => router.post('/cms/unit/nakes/panggil-berikutnya', { unit: unit.code }, { preserveScroll: true })}
                                    className={cn(buttonClass.primary, 'px-3 py-2 disabled:opacity-50')}
                                >
                                    <BellRing size={14} />
                                    Panggil berikutnya{callableUnits.length > 1 ? ` · ${unit.short}` : ''}
                                </button>
                            ))}
                        </div>

                        <Panel title={`Antrean pemeriksaan (${activeItems.length})`}>
                            {activeItems.length === 0 ? <EmptyState>Tidak ada pasien yang menunggu di unit ini.</EmptyState> : <WorkList items={activeItems} recommendedIds={recommendedIds} />}
                        </Panel>

                        {sampleItems.length > 0 && (
                            <Panel title={`Sampel diambil · menunggu input hasil (${sampleItems.length})`}>
                                <p className="-mt-2 mb-2 text-xs text-slate-500">Pasien sudah lanjut ke unit lain. Isi hasil setelah pemeriksaan sampel selesai; resume menunggu hasil ini.</p>
                                <WorkList items={sampleItems} recommendedIds={[]} />
                            </Panel>
                        )}

                        <Panel title={`Sudah dikerjakan hari ini (${finishedItems.length})`}>
                            {finishedItems.length === 0 ? <EmptyState>Belum ada hasil yang dikirim hari ini.</EmptyState> : <WorkList items={finishedItems} recommendedIds={[]} />}
                        </Panel>
                    </div>

                    <PatientBoard board={board} />
                </>
            )}
        </CmsLayout>
    );
}

function WorkList({ items, recommendedIds }: { items: UnitWorkItem[]; recommendedIds: number[] }) {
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
                    {(recommendedIds.includes(item.id) || item.alert) && (
                        <div className="flex basis-full flex-wrap gap-2 text-xs">
                            {recommendedIds.includes(item.id) && (
                                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 font-semibold text-emerald-700">
                                    <Star size={12} /> Rekomendasi berikutnya
                                </span>
                            )}
                            {item.alert && (
                                <span className="inline-flex items-center gap-1 rounded-full bg-red-50 px-2.5 py-1 font-semibold text-red-700">
                                    <AlertTriangle size={12} /> {item.alert}
                                </span>
                            )}
                        </div>
                    )}
                    <div className="flex w-full items-center justify-between gap-3 sm:w-auto">
                        <div className="text-xs sm:w-40">
                            <StationStatusBadge status={item.status} />
                            {item.status === 'IN_PROGRESS' && item.startedAt && <p className="mt-1 text-slate-500">sejak {durationSince(item.startedAt)} lalu</p>}
                            {item.status === 'CALLED' && item.calledAt && <p className="mt-1 text-slate-500">dipanggil {durationSince(item.calledAt)} lalu</p>}
                            {item.status === 'SAMPLE_TAKEN' && item.documentNumber && <p className="mt-1 font-mono text-slate-500">{item.documentNumber}</p>}
                            {item.status === 'NOT_PERFORMED' && <p className="mt-1 text-red-600">{item.notPerformedReason}</p>}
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
            <span className="rounded-xl bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-700" title="Belum bisa dipanggil ke unit ini">
                {item.busyAt}
            </span>
        );
    }

    if (item.status === 'WAITING') {
        return (
            <button type="button" onClick={() => router.post(`${href}/panggil`, {}, { preserveScroll: true })} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                <BellRing size={14} />
                Panggil
            </button>
        );
    }

    if (item.status === 'CALLED' && item.code === 'LAB') {
        return (
            <div className="flex flex-wrap gap-2">
                <button type="button" onClick={() => router.post(`${href}/lewati`, {}, { preserveScroll: true })} className={cn(buttonClass.secondary, 'px-3 py-2')} title="Pasien tidak datang: pindah ke akhir antrean">
                    <SkipForward size={14} />
                    Tidak hadir
                </button>
                <button type="button" onClick={() => router.post(`${href}/sampel`, {}, { preserveScroll: true })} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                    <TestTube size={14} />
                    Sampel diambil
                </button>
                <button type="button" onClick={() => router.post(`${href}/sampel`, { next: true }, { preserveScroll: true })} className={cn(buttonClass.primary, 'px-3 py-2')} title="Sampel diambil, lalu panggil pasien berikutnya">
                    <BellRing size={14} />
                    Diambil & berikutnya
                </button>
            </div>
        );
    }

    if (item.status === 'SAMPLE_TAKEN') {
        return (
            <Link href={href} className={cn(buttonClass.primary, 'px-3 py-2')}>
                Isi hasil lab
            </Link>
        );
    }

    if (item.status === 'CALLED') {
        return (
            <div className="flex gap-2">
                <button type="button" onClick={() => router.post(`${href}/lewati`, {}, { preserveScroll: true })} className={cn(buttonClass.secondary, 'px-3 py-2')} title="Pasien tidak datang: pindah ke akhir antrean">
                    <SkipForward size={14} />
                    Tidak hadir
                </button>
                <button type="button" onClick={() => router.post(`${href}/mulai`)} className={cn(buttonClass.primary, 'px-3 py-2')}>
                    <Play size={14} />
                    Mulai
                </button>
            </div>
        );
    }

    if (item.status === 'NOT_PERFORMED' && (item.followUpPlan === 'SUSULAN' || item.followUpPlan === 'RUJUKAN')) {
        return (
            <Link href={href} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                Isi hasil {item.followUpPlan === 'SUSULAN' ? 'susulan' : 'rujukan'}
            </Link>
        );
    }

    return (
        <Link href={href} className={cn(item.status === 'IN_PROGRESS' ? buttonClass.primary : buttonClass.secondary, 'px-3 py-2')}>
            {item.status === 'IN_PROGRESS' ? 'Isi hasil' : 'Lihat'}
        </Link>
    );
}
