import { Link } from '@inertiajs/react';
import { Activity, AlertTriangle, FileCheck2, ShieldCheck, Stethoscope } from 'lucide-react';

import { EmptyState, FitBadge, QueueNumber, StatCard } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import PatientBoard, { type PatientBoardData } from '@/components/cms/patient-board';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { durationSince, workAreaLabel } from '@/lib/clinic';
import { cn, formatLongDate, localDate } from '@/lib/utils';
import type { FitStatus, ResultFlag, Visit } from '@/types/clinic';

type PoliMcuHomeProps = {
    board: PatientBoardData;
    staffName: string | null;
    physicalQueue: Visit[];
    readyForResume: Visit[];
    inStations: number;
    findings: { visitId: string; patientName: string; station: string; result: string | null; flag: ResultFlag }[];
    fitSummary: { value: FitStatus; label: string; count: number }[];
};

function isBeingExamined(visit: Visit): boolean {
    return visit.stations?.find((station) => station.code === 'FIS')?.status === 'IN_PROGRESS';
}

export default function PoliMcuHome({ staffName, physicalQueue, readyForResume, inStations, findings, fitSummary, board }: PoliMcuHomeProps) {
    const fitTotal = fitSummary.reduce((total, item) => total + item.count, 0);
    const hasExamining = physicalQueue.some((visit) => isBeingExamined(visit));

    return (
        <CmsLayout
            title={`Halo, ${staffName ?? 'Dokter'}`}
            description={`Koordinator & Dokter Okupasi · ${formatLongDate(localDate())}`}
            actions={
                <>
                    <Link href="/cms/poli-mcu/monitoring" className={buttonClass.secondary}>
                        <Activity size={16} />
                        Monitoring stasiun
                    </Link>
                    <Link href="/cms/poli-mcu/pemeriksaan" className={buttonClass.primary}>
                        <Stethoscope size={16} />
                        Panggil peserta berikutnya
                    </Link>
                </>
            }
        >
            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4 xl:grid-cols-4">
                <StatCard icon={Stethoscope} label="Menunggu pemeriksaan fisik" value={physicalQueue.length} hint={physicalQueue[0] ? `Urutan pertama ${physicalQueue[0].queueNumber}` : 'Antrean kosong'} />
                <StatCard icon={Activity} label="Di stasiun penunjang" value={inStations} hint="Lab, Rontgen, Spiro, Audio, EKG" />
                <StatCard icon={ShieldCheck} label="Siap resume" value={readyForResume.length} hint="Semua stasiun selesai" />
                <StatCard icon={FileCheck2} label="Fit to Work hari ini" value={fitTotal} hint={`${fitSummary.find((item) => item.value === 'FIT_WITH_NOTE')?.count ?? 0} dengan catatan`} />
            </div>

            <div className="grid gap-4 sm:gap-6 xl:grid-cols-[1.6fr_1fr]">
                <div className="space-y-6">
                    <Panel title="Antrean pemeriksaan fisik">
                        {physicalQueue.length === 0 ? (
                            <EmptyState>Tidak ada peserta menunggu pemeriksaan fisik.</EmptyState>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {physicalQueue.map((visit, index) => {
                                    const isExamining = isBeingExamined(visit);
                                    const isNext = isExamining || (!hasExamining && index === 0);

                                    return (
                                        <li key={visit.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
                                            <QueueNumber value={visit.queueNumber} />
                                            <div className="min-w-0 flex-1">
                                                <p className="font-semibold text-navy">{visit.patient.name}</p>
                                                <p className="text-xs text-slate-500">
                                                    {visit.patient.companyName ?? 'Umum'} · {visit.patient.jobPosition ?? '-'}
                                                </p>
                                            </div>
                                            <div className="text-xs">
                                                <p className="font-semibold text-navy">{visit.mcuTypeLabel}</p>
                                                <p className="text-slate-500">{visit.packageName}</p>
                                            </div>
                                            <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', visit.patient.workArea === 'UNDERGROUND' ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600')}>
                                                {workAreaLabel(visit.patient.workArea)}
                                            </span>
                                            <span className="w-16 text-right text-xs text-slate-500">{isExamining ? <b className="text-amber-600">Diperiksa</b> : durationSince(visit.registeredAt)}</span>
                                            <Link href={`/cms/poli-mcu/pemeriksaan/${visit.id}`} className={isNext ? buttonClass.primary : buttonClass.secondary}>
                                                {isExamining ? 'Lanjutkan' : 'Periksa'}
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </Panel>

                    <Panel title="Siap resume" actions={<Link href="/cms/poli-mcu/resume" className={buttonClass.secondary}>Buka resume</Link>}>
                        {readyForResume.length === 0 ? (
                            <EmptyState>Belum ada peserta yang selesai semua stasiun.</EmptyState>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {readyForResume.map((visit) => (
                                    <li key={visit.id} className="flex items-center gap-3 py-3 text-sm">
                                        <QueueNumber value={visit.queueNumber} />
                                        <span className="min-w-0 flex-1 font-semibold text-navy">{visit.patient.name}</span>
                                        <Link href={`/cms/poli-mcu/resume/${visit.id}`} className={buttonClass.primary}>
                                            Resume
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>

                <div className="space-y-6">
                    <Panel title="Temuan perlu perhatian">
                        <p className="-mt-2 mb-3 text-xs text-slate-500">Ditandai otomatis dari hasil stasiun hari ini.</p>
                        {findings.length === 0 ? (
                            <EmptyState>Tidak ada temuan.</EmptyState>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {findings.map((finding, index) => (
                                    <li key={`${finding.visitId}-${index}`} className="flex gap-3 py-3 text-sm">
                                        <AlertTriangle size={17} className={cn('mt-0.5 shrink-0', finding.flag === 'CRITICAL' ? 'text-red-600' : 'text-amber-500')} />
                                        <div className="min-w-0">
                                            <p className="font-semibold text-navy">
                                                {finding.patientName} <span className="font-normal text-slate-500">· {finding.station}</span>
                                            </p>
                                            <p className="text-xs text-slate-500">{finding.result}</p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    <Panel title="Hasil Fit to Work hari ini">
                        <ul className="space-y-3">
                            {fitSummary.map((item) => (
                                <li key={item.value} className="flex items-center gap-3 text-sm">
                                    <FitBadge decision={item.value} />
                                    <span className="flex-1 text-right text-xs text-slate-500">{fitTotal ? ((item.count / fitTotal) * 100).toFixed(1) : '0.0'}%</span>
                                    <b className="w-10 text-right text-navy">{item.count}</b>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>
            </div>

            <PatientBoard board={board} />
        </CmsLayout>
    );
}
