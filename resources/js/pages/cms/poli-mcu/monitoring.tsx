import { Link, usePoll } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { useMemo, useState } from 'react';

import { EmptyState, FitBadge, ProgressBar, QueueNumber, Segmented, StatCard } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { durationSince, stationStatusLabels } from '@/lib/clinic';
import { cn } from '@/lib/utils';
import type { StationInfo, Visit, VisitStation } from '@/types/clinic';
import { Activity, ShieldCheck, Users } from 'lucide-react';

type MonitoringProps = {
    visits: Visit[];
    stations: StationInfo[];
    readyCount: number;
    /** Poli MCU (dan Super User) bisa membuka halaman pemeriksaan dari kolom dokter. Monitoring hanya untuk memantau. */
    canRecord: boolean;
};

/** Tampilan diperbarui otomatis agar posisi peserta berpindah tanpa memuat ulang halaman. */
const REFRESH_INTERVAL_MS = 5000;

type Filter = 'RUNNING' | 'READY' | 'DONE' | 'ALL';

const isComplete = (visit: Visit) => (visit.stations ?? []).length > 0 && (visit.stations ?? []).every((station) => station.status === 'DONE' || station.status === 'NOT_PERFORMED');

/**
 * Monitoring stasiun: posisi setiap peserta MCU hari ini.
 * Diperbarui otomatis tiap 5 detik. Hanya untuk memantau: status stasiun berubah dari dasbor
 * masing-masing unit (tombol panggil/mulai dan simpan hasil).
 */
export default function Monitoring({ visits, stations, readyCount, canRecord }: MonitoringProps) {
    const [filter, setFilter] = useState<Filter>('RUNNING');

    usePoll(REFRESH_INTERVAL_MS, { only: ['visits', 'stations', 'readyCount'] });

    const rows = useMemo(
        () =>
            visits.filter((visit) => {
                if (filter === 'RUNNING') return !isComplete(visit);
                if (filter === 'READY') return isComplete(visit) && !visit.fitToWork;
                if (filter === 'DONE') return !!visit.fitToWork;
                return true;
            }),
        [visits, filter],
    );

    const load = stations.map((station) => {
        const rowsForStation = visits.flatMap((visit) => (visit.stations ?? []).filter((item) => item.code === station.code));

        return {
            ...station,
            waiting: rowsForStation.filter((item) => item.status === 'WAITING').length,
            inProgress: rowsForStation.filter((item) => item.status === 'IN_PROGRESS').length,
        };
    });
    // Pemeriksaan fisik dokter Poli MCU (stasiun FIS), beserta nama dokter yang memeriksa.
    const physicalOf = (visit: Visit) => visit.stations?.find((item) => item.code === 'FIS');
    const doctorLoad = {
        waiting: visits.filter((visit) => physicalOf(visit)?.status === 'WAITING').length,
        inProgress: visits.filter((visit) => physicalOf(visit)?.status === 'IN_PROGRESS').length,
    };
    const busiest = [...load].sort((a, b) => b.waiting - a.waiting)[0];
    const idle = load.filter((station) => station.inProgress === 0 && busiest && station.waiting < busiest.waiting - 1).map((station) => station.short);

    return (
        <CmsLayout title="Monitoring Stasiun" description="Posisi setiap peserta MCU hari ini. Diperbarui otomatis setiap 5 detik.">
            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4 xl:grid-cols-4">
                <StatCard icon={Users} label="Peserta MCU hari ini" value={visits.length} hint={`${visits.filter(isComplete).length} selesai semua stasiun`} />
                <StatCard icon={Activity} label="Masih berjalan" value={visits.filter((visit) => !isComplete(visit)).length} />
                <StatCard icon={AlertTriangle} label="Stasiun terpadat" value={busiest?.waiting ? busiest.short : '—'} hint={busiest?.waiting ? `${busiest.waiting} menunggu` : 'Semua lancar'} />
                <StatCard icon={ShieldCheck} label="Siap resume" value={readyCount} hint="Menunggu keputusan dokter" />
            </div>

            {busiest && busiest.waiting > 2 && (
                <p className="mb-6 flex gap-2 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                    <AlertTriangle size={18} className="shrink-0" />
                    <span>
                        <b>{busiest.label}</b> padat ({busiest.waiting} menunggu).
                        {idle.length > 0 && <> Arahkan peserta ke stasiun yang sedang kosong lebih dulu: <b>{idle.join(', ')}</b>.</>}
                    </span>
                </p>
            )}


            <Panel>
                <div className="mb-4 flex flex-wrap items-center gap-3">
                    <Segmented
                        value={filter}
                        onChange={setFilter}
                        options={[
                            { value: 'RUNNING', label: 'Berjalan' },
                            { value: 'READY', label: 'Siap resume' },
                            { value: 'DONE', label: 'Selesai' },
                            { value: 'ALL', label: 'Semua' },
                        ]}
                    />
                    <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500 sm:ml-auto">
                        {LEGEND.map((entry) => (
                            <span key={entry.label} className="flex items-center gap-1.5 whitespace-nowrap">
                                <i className={cn('h-3 w-3 shrink-0 rounded', entry.className)} />
                                {entry.label}
                            </span>
                        ))}
                    </div>
                </div>

                {rows.length === 0 ? (
                    <EmptyState>Tidak ada peserta pada filter ini.</EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b border-line text-xs text-slate-500 uppercase">
                                    <th className="hidden px-2 py-3 text-left sm:table-cell">No</th>
                                    <th className="sticky left-0 z-10 bg-white px-2 py-3 text-left">Peserta</th>
                                    <th title="Pemeriksaan fisik oleh dokter Poli MCU" className="border-r border-line px-2 py-3 text-center">Pemeriksaan Fisik</th>
                                    {stations.map((station) => (
                                        <th key={station.code} title={station.label} className={cn('px-2 py-3 text-center', busiest?.code === station.code && busiest.waiting > 0 && 'text-amber-600')}>
                                            {station.short}
                                        </th>
                                    ))}
                                    <th className="px-2 py-3 text-left">Progres</th>
                                    <th className="px-2 py-3 text-left">Lama</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {rows.map((visit) => (
                                    <tr key={visit.id}>
                                        <td className="hidden px-2 py-2 sm:table-cell">
                                            <QueueNumber value={visit.queueNumber} />
                                        </td>
                                        {/* Kolom peserta menempel di kiri saat tabel digeser di HP. */}
                                        <td className="sticky left-0 z-10 min-w-36 bg-white px-2 py-2">
                                            <p className="font-mono text-[11px] font-bold text-primary sm:hidden">{visit.queueNumber}</p>
                                            <p className="font-semibold text-navy">{visit.patient.name}</p>
                                            <p className="text-xs text-slate-500">{visit.packageName}</p>
                                        </td>
                                        <td className="min-w-28 border-r border-line px-2 py-2 text-center">
                                            <DoctorCell visit={visit} station={physicalOf(visit)} canRecord={canRecord} />
                                        </td>
                                        {stations.map((info) => {
                                            const station = visit.stations?.find((item) => item.code === info.code);

                                            return (
                                                <td key={info.code} className="px-2 py-2 text-center">
                                                    {station ? (
                                                        <span
                                                            title={`${station.label}: ${stationStatusLabels[station.status]}${station.result ? ` — ${station.result}` : ''}`}
                                                            className={cn(
                                                                'mx-auto flex h-7 w-7 items-center justify-center rounded-md transition',
                                                                stationCellClass(station),
                                                            )}
                                                        />
                                                    ) : (
                                                        <span className="text-slate-300">—</span>
                                                    )}
                                                </td>
                                            );
                                        })}
                                        <td className="px-2 py-2">
                                            <ProgressBar value={visit.progress ?? 0} className="w-20" />
                                            <p className="text-xs text-slate-500">{visit.progress ?? 0}%</p>
                                        </td>
                                        <td className="px-2 py-2 text-xs">
                                            {visit.fitToWork ? (
                                                <FitBadge decision={visit.fitToWork.decision} />
                                            ) : isComplete(visit) ? (
                                                canRecord ? (
                                                    <Link href={`/cms/poli-mcu/resume/${visit.id}`} className={buttonClass.primary}>
                                                        Resume
                                                    </Link>
                                                ) : (
                                                    <span className="font-semibold text-primary">Siap resume</span>
                                                )
                                            ) : (
                                                durationSince(visit.registeredAt)
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr className="border-t border-line text-xs text-slate-500">
                                    <td className="hidden sm:table-cell" />
                                    <td className="sticky left-0 z-10 bg-white px-2 py-2">Menunggu / diperiksa</td>
                                    <td className="border-r border-line px-2 py-2 text-center">
                                        <b className="text-navy">{doctorLoad.waiting}</b> / {doctorLoad.inProgress}
                                    </td>
                                    {load.map((station) => (
                                        <td key={station.code} className="px-2 py-2 text-center">
                                            <b className="text-navy">{station.waiting}</b> / {station.inProgress}
                                        </td>
                                    ))}
                                    <td colSpan={2} />
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                )}
            </Panel>
        </CmsLayout>
    );
}

/** Status pemeriksaan dokter Poli MCU; Poli MCU bisa langsung membuka halaman pemeriksaan. */
function DoctorCell({ visit, station, canRecord }: { visit: Visit; station: VisitStation | undefined; canRecord: boolean }) {
    if (!station) {
        return <span className="text-slate-300">—</span>;
    }

    const className = cn('mx-auto flex h-7 w-7 items-center justify-center rounded-md transition', stationCellClass(station));
    const doctorName = station.recordedBy ?? station.performedBy ?? null;
    const title = `Pemeriksaan fisik: ${stationStatusLabels[station.status]}${doctorName ? ` · ${doctorName}` : ''}${station.result ? ` — ${station.result}` : ''}`;

    return (
        <div className="flex flex-col items-center gap-1">
            {canRecord ? (
                <Link href={`/cms/poli-mcu/pemeriksaan/${visit.id}`} title={title} className={cn(className, 'hover:ring-2 hover:ring-primary/40')} />
            ) : (
                <span title={title} className={className} />
            )}
            <span className={cn('max-w-32 truncate text-[11px] leading-tight', doctorName ? 'text-slate-600' : 'text-slate-400')}>{doctorName ?? 'Belum ada dokter'}</span>
        </div>
    );
}

type CellState = Pick<VisitStation, 'status'>;

/**
 * Status monitoring disederhanakan menjadi empat (detail status asli tetap terlihat saat kursor diarahkan ke kotak):
 * Selesai · Sedang diperiksa · Belum dibaca (hasil belum dibaca dokter / sampel lab belum diisi) · Menunggu.
 */
function simpleStatus(station: CellState): 'DONE' | 'ACTIVE' | 'UNREAD' | 'WAITING' {
    switch (station.status) {
        case 'DONE':
        case 'NOT_PERFORMED':
            return 'DONE';
        case 'CALLED':
        case 'IN_PROGRESS':
            return 'ACTIVE';
        case 'AWAITING_READING':
        case 'SAMPLE_TAKEN':
            return 'UNREAD';
        default:
            return 'WAITING';
    }
}

const SIMPLE_CLASSES = {
    DONE: 'bg-emerald-500',
    ACTIVE: 'bg-amber-400',
    UNREAD: 'bg-sky-300',
    WAITING: 'bg-slate-200',
} as const;

function stationCellClass(station: CellState): string {
    return SIMPLE_CLASSES[simpleStatus(station)];
}

const LEGEND: { label: string; className: string }[] = [
    { label: 'Selesai', className: SIMPLE_CLASSES.DONE },
    { label: 'Sedang diperiksa', className: SIMPLE_CLASSES.ACTIVE },
    { label: 'Belum dibaca', className: SIMPLE_CLASSES.UNREAD },
    { label: 'Menunggu', className: SIMPLE_CLASSES.WAITING },
];
