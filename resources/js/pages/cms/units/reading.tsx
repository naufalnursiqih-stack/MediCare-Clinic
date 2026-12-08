import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { AlertTriangle, CheckCircle2, FileSearch, Hourglass } from 'lucide-react';

import { EmptyState, FlagBadge, QueueNumber, StatCard } from '@/components/cms/clinic-ui';
import PatientBoard, { type PatientBoardData } from '@/components/cms/patient-board';
import { Panel } from '@/components/cms/ui';
import { UnitTabs } from '@/components/cms/unit-ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { durationSince } from '@/lib/clinic';
import { cn, formatDateTime, formatLongDate, localDate } from '@/lib/utils';
import type { UnitWorkItem } from '@/types/units';

type ReadingUnit = { code: string; label: string; short: string; unit: string; awaiting: number };

type ReadingDashboardProps = {
    staffName: string | null;
    selectedUnit: string | null;
    units: ReadingUnit[];
    stats: { awaiting: number; oldestSubmittedAt: string | null; readToday: number; critical: number };
    awaiting: UnitWorkItem[];
    readToday: UnitWorkItem[];
    board: PatientBoardData;
};

/** Dasbor Dokter Pembaca: hasil unggahan nakes yang menunggu dibaca, yang terlama di atas. */
export default function ReadingDashboard({ staffName, selectedUnit, units, stats, awaiting, readToday, board }: ReadingDashboardProps) {
    const unitNames = units.map((unit) => unit.label).join(', ');

    return (
        <CmsLayout
            title={`Halo, ${staffName ?? 'Dokter'}`}
            description={`Dokter Pembaca${unitNames ? ` · ${unitNames}` : ''} · ${formatLongDate(localDate())}`}
            actions={
                awaiting[0] && (
                    <Link href={`/cms/unit/baca/${awaiting[0].id}`} className={buttonClass.primary}>
                        <FileSearch size={16} />
                        Baca hasil berikutnya
                    </Link>
                )
            }
        >
            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4 xl:grid-cols-4">
                <StatCard icon={Hourglass} label="Menunggu dibaca" value={stats.awaiting} hint="Dari semua tanggal" />
                <StatCard icon={FileSearch} label="Terlama menunggu" value={stats.oldestSubmittedAt ? durationSince(stats.oldestSubmittedAt) : '-'} hint="Sejak dikirim nakes" />
                <StatCard icon={CheckCircle2} label="Dibaca hari ini" value={stats.readToday} hint="Hasil masuk ke Poli MCU" />
                <StatCard icon={AlertTriangle} label="Temuan kritis hari ini" value={stats.critical} hint="Perlu tindak lanjut" />
            </div>

            <UnitTabs baseUrl="/cms/unit/baca" units={units} selected={selectedUnit} count={(code) => units.find((unit) => unit.code === code)?.awaiting ?? 0} />

            <div className="space-y-6">
                <Panel title={`Menunggu dibaca (${awaiting.length})`}>
                    {awaiting.length === 0 ? (
                        <EmptyState>Tidak ada hasil yang menunggu dibaca.</EmptyState>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {awaiting.map((item) => (
                                <ReadingRow key={item.id} item={item}>
                                    <div className="w-36 text-xs text-slate-500">
                                        <p>Dikirim {item.submittedAt ? formatDateTime(item.submittedAt) : '-'}</p>
                                        <p>{item.performedBy ?? '-'} · {item.attachmentsCount} file</p>
                                    </div>
                                    <Link href={`/cms/unit/baca/${item.id}`} className={cn(buttonClass.primary, 'px-3 py-2')}>
                                        Baca
                                    </Link>
                                </ReadingRow>
                            ))}
                        </ul>
                    )}
                </Panel>

                <Panel title={`Sudah dibaca hari ini (${readToday.length})`}>
                    {readToday.length === 0 ? (
                        <EmptyState>Belum ada hasil yang dibaca hari ini.</EmptyState>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {readToday.map((item) => (
                                <ReadingRow key={item.id} item={item}>
                                    <div className="w-56 text-xs">
                                        <FlagBadge flag={item.flag} />
                                        <p className="mt-1 line-clamp-2 text-slate-500" title={item.result ?? undefined}>{item.result}</p>
                                    </div>
                                    <Link href={`/cms/unit/baca/${item.id}`} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                                        Lihat
                                    </Link>
                                </ReadingRow>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>

            <PatientBoard board={board} />
        </CmsLayout>
    );
}

function ReadingRow({ item, children }: { item: UnitWorkItem; children: ReactNode }) {
    return (
        <li className="flex flex-wrap items-center gap-x-3 gap-y-2 py-3 text-sm">
            <div className="flex min-w-0 basis-full items-start gap-3 sm:basis-0 sm:grow">
                <QueueNumber value={item.visit.queueNumber} />
                <div className="min-w-0 flex-1">
                    <p className="font-semibold break-words text-navy">{item.visit.patientName}</p>
                    <p className="text-xs text-slate-500">{[item.visit.companyName ?? 'Umum', item.visit.jobPosition, formatLongDate(item.visit.visitDate)].filter(Boolean).join(' · ')}</p>
                </div>
                <span className="shrink-0 rounded-full bg-primary-soft px-2.5 py-1 text-xs font-semibold text-primary">{item.short}</span>
            </div>
            <div className="flex w-full flex-wrap items-center justify-end gap-3 sm:w-auto">{children}</div>
        </li>
    );
}
