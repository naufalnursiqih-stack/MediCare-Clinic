import { Link, useForm } from '@inertiajs/react';
import { AlertTriangle, Check, X } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

import { EmptyState, FitBadge, ProgressBar, QueueNumber, Segmented, StatCard } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { durationSince, flagLabels, stationStatusLabels } from '@/lib/clinic';
import { cn } from '@/lib/utils';
import type { ResultFlag, StationInfo, StationStatus, Visit, VisitStation } from '@/types/clinic';
import { Activity, ShieldCheck, Users } from 'lucide-react';

type MonitoringProps = {
    visits: Visit[];
    stations: StationInfo[];
    readyCount: number;
};

type Filter = 'RUNNING' | 'READY' | 'DONE' | 'ALL';

const isComplete = (visit: Visit) => (visit.stations ?? []).length > 0 && (visit.stations ?? []).every((station) => station.status === 'DONE');

/**
 * Monitoring stasiun: posisi setiap peserta MCU hari ini.
 * Klik sel untuk mencatat hasil stasiun (sementara, sampai role unit Lab/Radiologi/dll. dibuat).
 */
export default function Monitoring({ visits, stations, readyCount }: MonitoringProps) {
    const [filter, setFilter] = useState<Filter>('RUNNING');
    const [editing, setEditing] = useState<{ visit: Visit; station: VisitStation } | null>(null);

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
    const busiest = [...load].sort((a, b) => b.waiting - a.waiting)[0];
    const idle = load.filter((station) => station.inProgress === 0 && busiest && station.waiting < busiest.waiting - 1).map((station) => station.short);

    return (
        <CmsLayout title="Monitoring Stasiun" description="Posisi setiap peserta MCU hari ini. Status berubah saat petugas unit menyimpan hasil.">
            <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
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

            {editing && <StationEditor key={editing.station.id} visit={editing.visit} station={editing.station} onClose={() => setEditing(null)} />}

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
                    <div className="ml-auto flex gap-4 text-xs text-slate-500">
                        <span className="flex items-center gap-1.5"><i className="h-3 w-3 rounded bg-emerald-500" />Selesai</span>
                        <span className="flex items-center gap-1.5"><i className="h-3 w-3 rounded bg-amber-400" />Diperiksa</span>
                        <span className="flex items-center gap-1.5"><i className="h-3 w-3 rounded bg-slate-200" />Menunggu</span>
                    </div>
                </div>

                {rows.length === 0 ? (
                    <EmptyState>Tidak ada peserta pada filter ini.</EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b border-line text-xs text-slate-500 uppercase">
                                    <th className="px-2 py-3 text-left">No</th>
                                    <th className="px-2 py-3 text-left">Peserta</th>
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
                                        <td className="px-2 py-2">
                                            <QueueNumber value={visit.queueNumber} />
                                        </td>
                                        <td className="px-2 py-2">
                                            <p className="font-semibold text-navy">{visit.patient.name}</p>
                                            <p className="text-xs text-slate-500">{visit.packageName}</p>
                                        </td>
                                        {stations.map((info) => {
                                            const station = visit.stations?.find((item) => item.code === info.code);

                                            return (
                                                <td key={info.code} className="px-2 py-2 text-center">
                                                    {station ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => setEditing({ visit, station })}
                                                            title={`${station.label}: ${stationStatusLabels[station.status]}${station.result ? ` — ${station.result}` : ''}`}
                                                            className={cn(
                                                                'mx-auto flex h-7 w-7 items-center justify-center rounded-md transition hover:ring-2 hover:ring-primary/40',
                                                                station.status === 'DONE' && (station.flag === 'NORMAL' ? 'bg-emerald-500 text-white' : station.flag === 'CRITICAL' ? 'bg-red-500 text-white' : 'bg-amber-500 text-white'),
                                                                station.status === 'IN_PROGRESS' && 'bg-amber-200',
                                                                station.status === 'WAITING' && 'bg-slate-200',
                                                            )}
                                                        >
                                                            {station.status === 'DONE' && <Check size={14} />}
                                                        </button>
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
                                                <Link href={`/cms/poli-mcu/resume/${visit.id}`} className={buttonClass.primary}>
                                                    Resume
                                                </Link>
                                            ) : (
                                                durationSince(visit.registeredAt)
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr className="border-t border-line text-xs text-slate-500">
                                    <td />
                                    <td className="px-2 py-2">Menunggu / diperiksa</td>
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

/** Catat status & ringkasan hasil satu stasiun. */
function StationEditor({ visit, station, onClose }: { visit: Visit; station: VisitStation; onClose: () => void }) {
    const form = useForm({
        status: station.status as StationStatus,
        result: station.result ?? '',
        flag: (station.flag ?? 'NORMAL') as ResultFlag,
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.patch(`/cms/poli-mcu/monitoring/stasiun/${station.id}`, { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <form onSubmit={handleSubmit} className="mb-6">
            <Panel
                title={`${station.label} · ${visit.patient.name}`}
                actions={
                    <button type="button" onClick={onClose} className="rounded-lg p-1 text-slate-400 hover:text-navy" aria-label="Tutup">
                        <X size={18} />
                    </button>
                }
            >
                <p className="-mt-2 mb-4 text-xs text-slate-500">
                    Unit {station.unit}. Hasil lengkap nantinya diisi oleh role unit terkait; di sini cukup ringkasan untuk resume.
                </p>
                <div className="grid gap-5 md:grid-cols-[auto_1fr]">
                    <FormField id="status" label="Status" error={form.errors.status}>
                        <Segmented
                            value={form.data.status}
                            onChange={(value) => form.setData('status', value)}
                            options={(['WAITING', 'IN_PROGRESS', 'DONE'] as StationStatus[]).map((value) => ({ value, label: stationStatusLabels[value] }))}
                        />
                    </FormField>
                    {form.data.status === 'DONE' && (
                        <FormField id="flag" label="Penanda hasil" error={form.errors.flag}>
                            <Segmented
                                value={form.data.flag}
                                onChange={(value) => form.setData('flag', value)}
                                options={(['NORMAL', 'ATTENTION', 'CRITICAL'] as ResultFlag[]).map((value) => ({ value, label: flagLabels[value] }))}
                            />
                        </FormField>
                    )}
                </div>
                {form.data.status === 'DONE' && (
                    <div className="mt-5">
                        <FormField id="result" label="Ringkasan hasil" error={form.errors.result}>
                            <input id="result" value={form.data.result} onChange={(event) => form.setData('result', event.target.value)} placeholder="mis. Takik 4 kHz telinga kiri 45 dB — NIHL ringan" className={inputClass(form.errors.result)} />
                        </FormField>
                    </div>
                )}
                <div className="mt-5 flex gap-3">
                    <button type="submit" disabled={form.processing} className={buttonClass.primary}>
                        Simpan
                    </button>
                    <button type="button" onClick={onClose} className={buttonClass.secondary}>
                        Batal
                    </button>
                </div>
            </Panel>
        </form>
    );
}
