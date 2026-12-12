import { Link, router } from '@inertiajs/react';
import { BellRing, Plus, Printer, Ruler, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import { EmptyState, FitBadge, ProgressBar, QueueNumber, Segmented, StationChips, VisitStatusBadge } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { durationSince, formatTime } from '@/lib/clinic';
import { cn, formatCurrency } from '@/lib/utils';
import type { Visit } from '@/types/clinic';

type PurposeFilter = 'ALL' | 'MCU' | 'GENERAL';

type QueueProps = {
    date: string;
    /** Filter jenis kunjungan dari server (null = semua). */
    purpose: 'MCU' | 'GENERAL' | null;
    purposeCounts: Record<PurposeFilter, number>;
    visits: Visit[];
    stationLoad: { code: string; short: string; label: string; waiting: number; inProgress: number; done: number }[];
};

type StatusFilter = 'ACTIVE' | 'WAITING' | 'IN_PROGRESS' | 'DONE' | 'ALL';

/**
 * Antrean & routing: posisi setiap peserta di stasiun pemeriksaan, status antropometri, dan cetak ulang slip.
 * Bisa disaring per jenis kunjungan: MCU (stasiun) atau Pelayanan Umum (Poli Umum).
 */
export default function Queue({ date, purpose, purposeCounts, visits, stationLoad }: QueueProps) {
    const [status, setStatus] = useState<StatusFilter>('ACTIVE');
    const [keyword, setKeyword] = useState('');

    const rows = useMemo(() => {
        const query = keyword.trim().toLowerCase();

        return visits.filter(
            (visit) =>
                (status === 'ALL' || (status === 'ACTIVE' ? visit.status !== 'DONE' : visit.status === status)) &&
                (!query || `${visit.queueNumber} ${visit.patient.name}`.toLowerCase().includes(query)),
        );
    }, [visits, status, keyword]);

    return (
        <CmsLayout
            title="Antrian & Routing"
            description="Status stasiun berubah otomatis saat petugas unit menyimpan hasil pemeriksaan."
            actions={
                <>
                    <input
                        type="date"
                        value={date}
                        onChange={(event) => router.get('/cms/front-office/antrian', { date: event.target.value, ...(purpose ? { purpose } : {}) }, { preserveState: true })}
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
                <div className="mb-6 grid grid-cols-3 gap-2 sm:grid-cols-4 sm:gap-3 lg:grid-cols-6 xl:grid-cols-10">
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
                    <Segmented<PurposeFilter>
                        value={purpose ?? 'ALL'}
                        onChange={(value) => router.get('/cms/front-office/antrian', { date, ...(value === 'ALL' ? {} : { purpose: value }) }, { preserveState: true, preserveScroll: true })}
                        size="sm"
                        options={[
                            { value: 'ALL', label: `Semua (${purposeCounts.ALL})` },
                            { value: 'MCU', label: `MCU (${purposeCounts.MCU})` },
                            { value: 'GENERAL', label: `Umum (${purposeCounts.GENERAL})` },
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
                    <div className="@container">
                        {/* Area sempit (HP, tablet, laptop dengan sidebar): kartu per pasien. Area lebar: tabel. */}
                        <div className="space-y-3 @4xl:hidden">
                            {rows.map((visit) => (
                                <div key={visit.id} className="rounded-xl border border-line p-4 text-sm">
                                    <div className="flex items-start gap-3">
                                        <QueueNumber value={visit.queueNumber} purpose={visit.purpose} />
                                        <div className="min-w-0 flex-1">
                                            <p className="font-semibold text-navy">{visit.patient.name}</p>
                                            <p className="text-xs text-slate-500">{visit.patient.companyName ?? 'Umum'}</p>
                                        </div>
                                        <StatusInfo visit={visit} />
                                    </div>
                                    <div className="mt-3">
                                        <ServiceInfo visit={visit} />
                                    </div>
                                    <div className="mt-3">
                                        <ProgressInfo visit={visit} />
                                    </div>
                                    <div className="mt-3 flex items-center justify-between gap-3 border-t border-slate-100 pt-3 text-xs">
                                        <div>
                                            <ArrivalInfo visit={visit} />
                                        </div>
                                        <RowActions visit={visit} />
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="hidden overflow-x-auto @4xl:block">
                            <table className="w-full min-w-[860px] text-left text-sm">
                                <thead>
                                    <tr className="border-b border-line text-xs tracking-wide text-slate-500 uppercase">
                                        <th className="px-3 py-3">No.</th>
                                        <th className="px-3 py-3">Pasien</th>
                                        <th className="px-3 py-3">Layanan</th>
                                        <th className="px-3 py-3">Progres</th>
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
                                                <ServiceInfo visit={visit} />
                                            </td>
                                            <td className="px-3 py-3">
                                                <ProgressInfo visit={visit} />
                                            </td>
                                            <td className="px-3 py-3 text-xs">
                                                <ArrivalInfo visit={visit} />
                                            </td>
                                            <td className="px-3 py-3">
                                                <StatusInfo visit={visit} />
                                            </td>
                                            <td className="px-3 py-3">
                                                <RowActions visit={visit} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </Panel>
        </CmsLayout>
    );
}

function ServiceInfo({ visit }: { visit: Visit }) {
    return (
        <>
            {visit.purpose === 'MCU' ? (
                <>
                    <p className="font-medium text-navy">{visit.packageName ?? '-'}</p>
                    <p className="text-xs text-slate-500">
                        MCU {visit.mcuTypeLabel}
                        {visit.includesTreadmill && ` · + Treadmill${visit.treadmillPrice ? ` (${formatCurrency(visit.treadmillPrice)})` : ''}`}
                    </p>
                </>
            ) : (
                <>
                    <p className="font-medium text-navy">{visit.purposeLabel}</p>
                    <p className="max-w-56 truncate text-xs text-slate-500" title={visit.complaint ?? undefined}>
                        {visit.complaint ?? '-'}
                        {visit.consultationFee !== null && ` · ${formatCurrency(visit.consultationFee)}`}
                    </p>
                </>
            )}
        </>
    );
}

function ProgressInfo({ visit }: { visit: Visit }) {
    return (
        <>
            {visit.purpose !== 'MCU' ? (
                <p className="text-xs text-slate-600">
                    {visit.destinationPoli ?? 'Poli Umum'}
                    {visit.consultation && <span className="block text-slate-500">Dx: {visit.consultation.diagnosis}</span>}
                </p>
            ) : visit.stations && visit.stations.length > 0 ? (
                <>
                    <StationChips stations={visit.stations} />
                    <ProgressBar value={visit.progress ?? 0} className="mt-2 max-w-56" />
                </>
            ) : (
                <span className="text-xs text-slate-400">—</span>
            )}
        </>
    );
}

function ArrivalInfo({ visit }: { visit: Visit }) {
    return (
        <>
            <p className="font-medium text-navy">{formatTime(visit.registeredAt)}</p>
            <p className="text-slate-500">{visit.status === 'DONE' ? 'selesai' : durationSince(visit.registeredAt)}</p>
        </>
    );
}

function StatusInfo({ visit }: { visit: Visit }) {
    return (
        <>
            {visit.fitToWork ? <FitBadge decision={visit.fitToWork.decision} /> : <VisitStatusBadge status={visit.status} label={visit.statusLabel} />}
        </>
    );
}

function RowActions({ visit }: { visit: Visit }) {
    if (visit.intakePending) {
        // Didaftarkan tanpa tanda vital: panggil ke meja tanda vital, ukur, lalu tanda tangan persetujuan.
        return (
            <div className="flex justify-end gap-1">
                <button
                    type="button"
                    onClick={() => router.post(`/cms/front-office/antrian/${visit.id}/panggil-vital`, {}, { preserveScroll: true })}
                    title="Panggil ke meja tanda vital (tampil di HP pasien & layar antrean)"
                    className="inline-flex items-center gap-1 rounded-lg bg-violet-50 px-2 py-2 text-xs font-semibold text-violet-700 hover:bg-violet-100"
                >
                    <BellRing size={16} />
                    {visit.vitalsCalledAt ? 'Panggil lagi' : 'Panggil'}
                </button>
                <Link
                    href={`/cms/front-office/antrian/${visit.id}/antropometri`}
                    title={visit.consentSigned ? 'Ukur tanda vital' : 'Ukur tanda vital, lalu tanda tangan persetujuan'}
                    className="inline-flex items-center gap-1 rounded-lg bg-amber-50 p-2 text-xs font-semibold text-amber-700 hover:bg-amber-100"
                >
                    <Ruler size={16} />
                    {visit.consentSigned ? 'Ukur vital' : 'Vital & consent'}
                </Link>
                <Link href={`/cms/kunjungan/${visit.id}/slip`} title="Cetak struk antrean" className="rounded-lg p-2 text-slate-400 hover:bg-slate-50 hover:text-primary">
                    <Printer size={16} />
                </Link>
            </div>
        );
    }

    return (
        <>
            <div className="flex justify-end gap-1">
                <Link
                    href={`/cms/front-office/antrian/${visit.id}/antropometri`}
                    title={visit.hasMeasurements ? 'Ubah antropometri' : 'Antropometri belum diukur'}
                    className={cn(
                        'inline-flex items-center gap-1 rounded-lg p-2 text-xs font-semibold',
                        visit.hasMeasurements ? 'text-slate-400 hover:bg-slate-50 hover:text-primary' : 'bg-amber-50 text-amber-700 hover:bg-amber-100',
                    )}
                >
                    <Ruler size={16} />
                    {!visit.hasMeasurements && 'Ukur'}
                </Link>
                <Link href={`/cms/kunjungan/${visit.id}/slip`} title="Cetak ulang slip" className="rounded-lg p-2 text-slate-400 hover:bg-slate-50 hover:text-primary">
                    <Printer size={16} />
                </Link>
            </div>
        </>
    );
}

