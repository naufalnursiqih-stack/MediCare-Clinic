import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import { EmptyState } from '@/components/cms/clinic-ui';
import { DataTable, Pagination, Panel } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatDateTime } from '@/lib/utils';
import type { PaginationMeta } from '@/types/api';

import { PriceDelta } from './prices';

export type PriceChangeRow = {
    id: number;
    type: string;
    typeLabel: string;
    subject: string;
    oldPrice: number | null;
    newPrice: number | null;
    reason: string | null;
    changedBy: string | null;
    changedByRole: string | null;
    changedAt: string;
};

type Filters = { type?: string; search?: string; from?: string; until?: string };

type PriceHistoryProps = {
    logs: { items: PriceChangeRow[]; meta: PaginationMeta };
    filters: Filters;
    types: { value: string; label: string }[];
};

/** Riwayat Perubahan Harga: siapa mengubah harga apa, kapan, dari berapa ke berapa, dan alasannya. */
export default function PriceHistory({ logs, filters, types }: PriceHistoryProps) {
    const [form, setForm] = useState<Filters>(filters);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get('/cms/finance/riwayat-harga', Object.fromEntries(Object.entries(form).filter(([, value]) => value)), { preserveState: true });
    }

    return (
        <CmsLayout title="Riwayat Perubahan Harga" description="Setiap perubahan harga paket, harga kontrak perusahaan, treadmill, dan tarif konsultasi tercatat otomatis. Catatan tidak dapat diubah atau dihapus.">
            <Panel>
                <form onSubmit={submit} className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_12rem_10rem_10rem_auto]">
                    <label className="relative">
                        <Search size={16} className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-slate-400" />
                        <input value={form.search ?? ''} onChange={(event) => setForm({ ...form, search: event.target.value })} placeholder="Cari paket, perusahaan, atau petugas" className={inputClass(undefined, 'pl-10!')} />
                    </label>
                    <select value={form.type ?? ''} onChange={(event) => setForm({ ...form, type: event.target.value })} className={inputClass()} aria-label="Jenis harga">
                        <option value="">Semua jenis</option>
                        {types.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </select>
                    <input type="date" value={form.from ?? ''} onChange={(event) => setForm({ ...form, from: event.target.value })} className={inputClass()} aria-label="Dari tanggal" />
                    <input type="date" value={form.until ?? ''} onChange={(event) => setForm({ ...form, until: event.target.value })} className={inputClass()} aria-label="Sampai tanggal" />
                    <button type="submit" className={buttonClass.primary}>
                        Terapkan
                    </button>
                </form>

                {logs.items.length === 0 ? (
                    <EmptyState>Belum ada perubahan harga yang sesuai filter.</EmptyState>
                ) : (
                    <DataTable
                        rows={logs.items}
                        rowKey={(row) => row.id}
                        columns={[
                            { label: 'Yang diubah', render: (row) => <><p className="font-semibold text-navy">{row.subject}</p><p className="text-xs text-slate-500">{row.typeLabel}</p></> },
                            { label: 'Harga', render: (row) => <PriceDelta oldPrice={row.oldPrice} newPrice={row.newPrice} /> },
                            { label: 'Alasan', render: (row) => <span className="text-xs">{row.reason ?? '-'}</span> },
                            { label: 'Diubah oleh', render: (row) => <><p className="font-semibold text-slate-700">{row.changedBy ?? '-'}</p><p className="text-xs text-slate-500">{row.changedByRole ?? '-'}</p></> },
                            { label: 'Waktu', render: (row) => <span className="text-xs text-slate-500">{formatDateTime(row.changedAt)}</span> },
                        ]}
                    />
                )}

                <Pagination meta={logs.meta} filters={filters as Record<string, string>} />
            </Panel>
        </CmsLayout>
    );
}
