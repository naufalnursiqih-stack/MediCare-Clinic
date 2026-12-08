import { Link } from '@inertiajs/react';
import { CheckCircle2, ClipboardList, Smartphone, Stethoscope } from 'lucide-react';

import { EmptyState, QueueNumber, StatCard } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import PatientBoard, { type PatientBoardData } from '@/components/cms/patient-board';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { durationSince, formatTime, genderLabel } from '@/lib/clinic';
import { cn, formatLongDate, localDate } from '@/lib/utils';
import type { Visit } from '@/types/clinic';

type PoliUmumHomeProps = {
    board: PatientBoardData;
    staffName: string | null;
    /** Sudah diverifikasi Front Office, menunggu / sedang diperiksa dokter. */
    waiting: Visit[];
    done: Visit[];
    /** Pasien portal yang belum diverifikasi Front Office. */
    waitingVerification: number;
};

/** Beranda Poli Umum: antrean pasien Pelayanan Umum hari ini dan pasien yang sudah selesai diperiksa. */
export default function PoliUmumHome({ staffName, waiting, done, waitingVerification, board }: PoliUmumHomeProps) {
    const next = waiting[0];

    return (
        <CmsLayout
            title={`Halo, ${staffName ?? 'Dokter'}`}
            description={`Poli Umum · ${formatLongDate(localDate())}`}
            actions={
                next && (
                    <Link href={`/cms/poli-umum/pemeriksaan/${next.id}`} className={buttonClass.primary}>
                        <Stethoscope size={16} />
                        {next.status === 'IN_PROGRESS' ? `Lanjutkan ${next.queueNumber}` : `Panggil ${next.queueNumber}`}
                    </Link>
                )
            }
        >
            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:grid-cols-3 sm:gap-4 max-sm:[&>*:last-child]:col-span-2">
                <StatCard icon={Stethoscope} label="Menunggu dokter" value={waiting.length} hint={next ? `Berikutnya ${next.queueNumber}` : 'Antrean kosong'} />
                <StatCard icon={CheckCircle2} label="Selesai diperiksa" value={done.length} hint="Hari ini" />
                <StatCard icon={Smartphone} label="Belum diverifikasi FO" value={waitingVerification} hint="Dari portal pasien" />
            </div>

            <div className="grid gap-4 sm:gap-6 xl:grid-cols-[1.4fr_1fr]">
                <Panel title="Antrean Poli Umum">
                    {waiting.length === 0 ? (
                        <EmptyState>Tidak ada pasien menunggu di Poli Umum.</EmptyState>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {waiting.map((visit, index) => {
                                const isExamining = visit.status === 'IN_PROGRESS';

                                return (
                                    <li key={visit.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
                                        <QueueNumber value={visit.queueNumber} purpose={visit.purpose} />
                                        <div className="min-w-0 flex-1">
                                            <p className="font-semibold text-navy">{visit.patient.name}</p>
                                            <p className="truncate text-xs text-slate-500">
                                                {visit.patient.age ?? '-'} th · {genderLabel(visit.patient.gender)} · {visit.complaint ?? 'Keluhan belum diisi'}
                                            </p>
                                        </div>
                                        <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', visit.hasMeasurements ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700')}>
                                            {visit.hasMeasurements ? 'Vital diukur' : 'Vital belum diukur'}
                                        </span>
                                        <span className="w-16 text-right text-xs text-slate-500">{isExamining ? <b className="text-amber-600">Diperiksa</b> : durationSince(visit.registeredAt)}</span>
                                        <Link href={`/cms/poli-umum/pemeriksaan/${visit.id}`} className={index === 0 ? buttonClass.primary : buttonClass.secondary}>
                                            {isExamining ? 'Lanjutkan' : 'Periksa'}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Panel>

                <Panel title="Selesai hari ini">
                    {done.length === 0 ? (
                        <EmptyState>Belum ada pasien selesai diperiksa.</EmptyState>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {done.map((visit) => (
                                <li key={visit.id}>
                                    <Link href={`/cms/poli-umum/pemeriksaan/${visit.id}`} className="flex items-center gap-3 py-2.5 text-sm hover:text-primary">
                                        <QueueNumber value={visit.queueNumber} purpose={visit.purpose} />
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium text-navy">{visit.patient.name}</p>
                                            <p className="truncate text-xs text-slate-500">
                                                <ClipboardList size={12} className="mr-1 inline" />
                                                {visit.consultation?.diagnosis ?? '-'}
                                            </p>
                                        </div>
                                        <span className="text-xs text-slate-500">{formatTime(visit.consultation?.examinedAt ?? null)}</span>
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
