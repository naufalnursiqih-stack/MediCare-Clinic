import { Link, router } from '@inertiajs/react';
import { AlertTriangle, FileText, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import { EmptyState, FitBadge } from '@/components/cms/clinic-ui';
import { DataTable, Pagination, Panel } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatLongDate } from '@/lib/utils';
import type { PaginationMeta } from '@/types/api';
import type { FitStatus, Option } from '@/types/clinic';

type HistoryRow = {
    id: string;
    visitDate: string;
    queueNumber: string | null;
    patientName: string;
    medicalRecordNumber: string | null;
    companyName: string | null;
    jobPosition: string | null;
    packageName: string | null;
    decision: FitStatus | null;
    certificateNumber: string | null;
    needsReview: boolean;
    allStationsDone: boolean;
};

type Filters = { search?: string; decision?: string; status?: string; from?: string; until?: string };

type HistoryProps = {
    visits: { items: HistoryRow[]; meta: PaginationMeta };
    filters: Filters;
    fitStatuses: Option[];
};

/** Riwayat MCU: peserta yang sudah diperiksa, dibuka kembali untuk melihat atau merevisi hasilnya. */
export default function History({ visits, filters, fitStatuses }: HistoryProps) {
    const [form, setForm] = useState<Filters>(filters);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get('/cms/poli-mcu/riwayat', Object.fromEntries(Object.entries(form).filter(([, value]) => value)), { preserveState: true });
    }

    return (
        <CmsLayout title="Riwayat MCU" description="Peserta yang sudah diperiksa. Buka resume atau pemeriksaan untuk melihat dan mengubah hasil; setiap perubahan dicatat sebagai revisi beralasan.">
            <Panel>
                <form onSubmit={submit} className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_11rem_11rem_10rem_10rem_auto]">
                    <label className="relative">
                        <Search size={16} className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-slate-400" />
                        <input value={form.search ?? ''} onChange={(event) => setForm({ ...form, search: event.target.value })} placeholder="Cari nama, No. RM, NIK, atau perusahaan" className={inputClass(undefined, 'pl-10!')} />
                    </label>
                    <select value={form.status ?? ''} onChange={(event) => setForm({ ...form, status: event.target.value })} className={inputClass()} aria-label="Status resume">
                        <option value="">Semua status</option>
                        <option value="decided">Sertifikat terbit</option>
                        <option value="pending">Belum resume</option>
                    </select>
                    <select value={form.decision ?? ''} onChange={(event) => setForm({ ...form, decision: event.target.value })} className={inputClass()} aria-label="Kesimpulan">
                        <option value="">Semua kesimpulan</option>
                        {fitStatuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </select>
                    <input type="date" value={form.from ?? ''} onChange={(event) => setForm({ ...form, from: event.target.value })} className={inputClass()} aria-label="Dari tanggal" />
                    <input type="date" value={form.until ?? ''} onChange={(event) => setForm({ ...form, until: event.target.value })} className={inputClass()} aria-label="Sampai tanggal" />
                    <button type="submit" className={buttonClass.primary}>
                        Terapkan
                    </button>
                </form>

                {visits.items.length === 0 ? (
                    <EmptyState>Tidak ada peserta yang sesuai filter.</EmptyState>
                ) : (
                    <DataTable
                        rows={visits.items}
                        rowKey={(row) => row.id}
                        columns={[
                            { label: 'Tanggal', render: (row) => <span className="text-xs whitespace-nowrap">{formatLongDate(row.visitDate)}</span> },
                            {
                                label: 'Peserta',
                                render: (row) => (
                                    <>
                                        <p className="font-semibold text-navy">{row.patientName}</p>
                                        <p className="text-xs text-slate-500">
                                            {[row.medicalRecordNumber, row.companyName ?? 'Umum', row.jobPosition].filter(Boolean).join(' · ')}
                                        </p>
                                    </>
                                ),
                            },
                            { label: 'Paket', render: (row) => <span className="text-xs">{row.packageName ?? '-'}</span> },
                            {
                                label: 'Kesimpulan',
                                render: (row) =>
                                    row.decision ? (
                                        <div className="space-y-1">
                                            <FitBadge decision={row.decision} />
                                            <p className="font-mono text-[11px] text-slate-500">{row.certificateNumber}</p>
                                            {row.needsReview && (
                                                <p className="flex items-center gap-1 text-[11px] font-semibold text-amber-700">
                                                    <AlertTriangle size={12} /> Perlu ditinjau ulang
                                                </p>
                                            )}
                                        </div>
                                    ) : (
                                        <span className="text-xs text-slate-500">{row.allStationsDone ? 'Siap resume' : 'Menunggu hasil unit'}</span>
                                    ),
                            },
                            {
                                label: 'Aksi',
                                render: (row) => (
                                    <div className="flex flex-wrap gap-2">
                                        <Link href={`/cms/poli-mcu/pemeriksaan/${row.id}`} className={buttonClass.secondary + ' px-3! py-1.5! text-xs!'}>
                                            Pemeriksaan
                                        </Link>
                                        {(row.decision || row.allStationsDone) && (
                                            <Link href={`/cms/poli-mcu/resume/${row.id}`} className={buttonClass.secondary + ' px-3! py-1.5! text-xs!'}>
                                                Resume
                                            </Link>
                                        )}
                                        {row.decision && (
                                            <Link href={`/cms/poli-mcu/sertifikat/${row.id}`} className={buttonClass.secondary + ' px-3! py-1.5! text-xs!'}>
                                                Sertifikat
                                            </Link>
                                        )}
                                        <a href={`/cms/poli-mcu/laporan/${row.id}`} target="_blank" rel="noreferrer" className={buttonClass.secondary + ' px-3! py-1.5! text-xs!'}>
                                            <FileText size={14} />
                                            Laporan
                                        </a>
                                    </div>
                                ),
                            },
                        ]}
                    />
                )}

                <Pagination meta={visits.meta} filters={filters as Record<string, string>} />
            </Panel>
        </CmsLayout>
    );
}
