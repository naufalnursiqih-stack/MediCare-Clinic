import { Link, router } from '@inertiajs/react';
import { CheckCircle2, Plus, Printer, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import { EmptyState, FitBadge, ProgressBar, QueueNumber, Segmented, StationChips, VisitStatusBadge } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { durationSince, formatTime } from '@/lib/clinic';
import type { Visit, VisitPurpose } from '@/types/clinic';

type QueueProps = {
    date: string;
    visits: Visit[];
    stationLoad: { code: string; short: string; label: string; waiting: number; inProgress: number; done: number }[];
};

type PurposeFilter = 'ALL' | VisitPurpose;
type StatusFilter = 'ACTIVE' | 'WAITING' | 'IN_PROGRESS' | 'DONE' | 'ALL';

/** Antrean & routing: posisi setiap pasien di stasiun pemeriksaan + cetak ulang slip. */
export default function Queue({ date, visits, stationLoad }: QueueProps) {
    const [purpose, setPurpose] = useState<PurposeFilter>('ALL');
    const [status, setStatus] = useState<StatusFilter>('ACTIVE');
    const [keyword, setKeyword] = useState('');

    const rows = useMemo(() => {
        const query = keyword.trim().toLowerCase();

        return visits.filter(
            (visit) =>
                (purpose === 'ALL' || visit.purpose === purpose) &&
                (status === 'ALL' || (status === 'ACTIVE' ? visit.status !== 'DONE' : visit.status === status)) &&
                (!query || `${visit.queueNumber} ${visit.patient.name}`.toLowerCase().includes(query)),
        );
    }, [visits, purpose, status, keyword]);

    const count = (value: PurposeFilter) => visits.filter((visit) => value === 'ALL' || visit.purpose === value).length;

    return (
        <CmsLayout
            title="Antrian & Routing"
            description="Status stasiun berubah otomatis saat petugas unit menyimpan hasil pemeriksaan."
            actions={
                <>
                    <input
                        type="date"
                        value={date}
                        onChange={(event) => router.get('/cms/front-office/antrian', { date: event.target.value }, { preserveState: true })}
                        className={inputClass(undefined, 'w-44')}
                    />
                    <Link href="/cms/front-office/pendaftaran" className={buttonClass.primary}>
                        <Plus size={16} />
                        Pendaftaran
                    </Link>
                </>
            }
        >
            {stationLoad.length > 0 && (
                <div className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6 xl:grid-cols-10">
                    {stationLoad.map((station) => (
                        <div key={station.code} className="rounded-xl border border-line bg-white p-3" title={station.label}>
                            <p className="text-xs font-semibold text-slate-500">{station.short}</p>
                            <p className="mt-1 text-xl font-bold text-navy">
                                {station.waiting}
                                <span className="ml-1 text-xs font-normal text-slate-500">menunggu</span>
                            </p>
                            <p className="text-xs text-amber-600">{station.inProgress ? `● ${station.inProgress} diperiksa` : ' '}</p>
                        </div>
                    ))}
                </div>
            )}

            <Panel>
                <div className="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center">
                    <Segmented
                        value={purpose}
                        onChange={setPurpose}
                        options={[
                            { value: 'ALL', label: `Semua (${count('ALL')})` },
                            { value: 'MCU', label: `MCU (${count('MCU')})` },
                            { value: 'GENERAL', label: `Berobat (${count('GENERAL')})` },
                            { value: 'CONTROL', label: `Kontrol (${count('CONTROL')})` },
                        ]}
                    />
                    <Segmented
                        value={status}
                        onChange={setStatus}
                        size="sm"
                        options={[
                            { value: 'ACTIVE', label: 'Aktif' },
                            { value: 'WAITING', label: 'Menunggu' },
                            { value: 'IN_PROGRESS', label: 'Diperiksa' },
                            { value: 'DONE', label: 'Selesai' },
                            { value: 'ALL', label: 'Semua' },
                        ]}
                    />
                    <div className="relative lg:ml-auto lg:w-72">
                        <Search size={17} className="absolute top-1/2 left-4 -translate-y-1/2 text-muted-icon" />
                        <input value={keyword} onChange={(event) => setKeyword(event.target.value)} placeholder="Cari nama / No. antrean" className={inputClass(undefined, 'pl-11')} />
                    </div>
                </div>

                {rows.length === 0 ? (
                    <EmptyState>Tidak ada antrean yang cocok dengan filter.</EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[860px] text-left text-sm">
                            <thead>
                                <tr className="border-b border-line text-xs tracking-wide text-slate-500 uppercase">
                                    <th className="px-3 py-3">No.</th>
                                    <th className="px-3 py-3">Pasien</th>
                                    <th className="px-3 py-3">Layanan</th>
                                    <th className="px-3 py-3">Progres stasiun</th>
                                    <th className="px-3 py-3">Datang</th>
                                    <th className="px-3 py-3">Status</th>
                                    <th className="px-3 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {rows.map((visit) => (
                                    <tr key={visit.id} className="align-top hover:bg-slate-50/60">
                                        <td className="px-3 py-3">
                                            <QueueNumber value={visit.queueNumber} purpose={visit.purpose} />
                                        </td>
                                        <td className="px-3 py-3">
                                            <p className="font-semibold text-navy">{visit.patient.name}</p>
                                            <p className="text-xs text-slate-500">
                                                {visit.patient.companyName ?? 'Umum'}
                                                {visit.patient.jobPosition && ` · ${visit.patient.jobPosition}`}
                                            </p>
                                        </td>
                                        <td className="px-3 py-3">
                                            <p className="font-medium text-navy">{visit.purpose === 'MCU' ? visit.packageName : visit.destinationPoli}</p>
                                            <p className="text-xs text-slate-500">{visit.purpose === 'MCU' ? `MCU ${visit.mcuTypeLabel}` : visit.complaint}</p>
                                        </td>
                                        <td className="px-3 py-3">
                                            {visit.stations && visit.stations.length > 0 ? (
                                                <>
                                                    <StationChips stations={visit.stations} />
                                                    <ProgressBar value={visit.progress ?? 0} className="mt-2 max-w-56" />
                                                </>
                                            ) : (
                                                <span className="text-xs text-slate-400">—</span>
                                            )}
                                        </td>
                                        <td className="px-3 py-3 text-xs">
                                            <p className="font-medium text-navy">{formatTime(visit.registeredAt)}</p>
                                            <p className="text-slate-500">{visit.status === 'DONE' ? 'selesai' : durationSince(visit.registeredAt)}</p>
                                        </td>
                                        <td className="px-3 py-3">
                                            {visit.fitToWork ? <FitBadge decision={visit.fitToWork.decision} /> : <VisitStatusBadge status={visit.status} label={visit.statusLabel} />}
                                        </td>
                                        <td className="px-3 py-3">
                                            <div className="flex justify-end gap-1">
                                                {visit.purpose !== 'MCU' && visit.status !== 'DONE' && (
                                                    <button
                                                        type="button"
                                                        title="Tandai selesai"
                                                        onClick={() => router.patch(`/cms/front-office/antrian/${visit.id}/selesai`, {}, { preserveScroll: true })}
                                                        className="rounded-lg p-2 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600"
                                                    >
                                                        <CheckCircle2 size={16} />
                                                    </button>
                                                )}
                                                <Link href={`/cms/kunjungan/${visit.id}/slip`} title="Cetak ulang slip" className="rounded-lg p-2 text-slate-400 hover:bg-slate-50 hover:text-primary">
                                                    <Printer size={16} />
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Panel>
        </CmsLayout>
    );
}
