import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';

import { statusLabels } from '@/lib/cms';
import { cn } from '@/lib/utils';
import type { PaginationMeta } from '@/types/api';

/** Kartu putih untuk mengelompokkan konten CMS. */
export function Panel({ title, actions, children, className }: { title?: string; actions?: ReactNode; children: ReactNode; className?: string }) {
    return (
        <section className={cn('rounded-xl border border-line bg-white p-3 shadow-sm sm:rounded-2xl sm:p-5', className)}>
            {(title || actions) && (
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2 sm:mb-4 sm:gap-3">
                    {title && <h2 className="font-bold text-navy">{title}</h2>}
                    {actions}
                </div>
            )}
            {children}
        </section>
    );
}

const badgeColors: Record<string, string> = {
    ACTIVE: 'bg-emerald-50 text-emerald-700',
    INACTIVE: 'bg-slate-100 text-slate-600',
    DRAFT: 'bg-amber-50 text-amber-700',
    EXPIRED: 'bg-red-50 text-red-700',
    MOU: 'bg-primary-soft text-primary',
    NON_MOU: 'bg-slate-100 text-slate-600',
};

/** Label status berwarna, contoh: Aktif / Nonaktif / Draf. */
export function StatusBadge({ value }: { value?: string | null }) {
    if (!value) return <span className="text-slate-400">-</span>;

    return (
        <span className={cn('inline-flex rounded-full px-2.5 py-1 text-xs font-semibold', badgeColors[value] ?? 'bg-slate-100 text-slate-600')}>
            {statusLabels[value] ?? value}
        </span>
    );
}

/** Daftar label–nilai untuk halaman detail. */
export function DetailList({ items }: { items: [string, ReactNode][] }) {
    return (
        <dl className="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
            {items.map(([label, value]) => (
                <div key={label}>
                    <dt className="text-xs text-slate-500">{label}</dt>
                    <dd className="mt-0.5 font-medium break-words text-navy">{value === null || value === undefined || value === '' ? '-' : value}</dd>
                </div>
            ))}
        </dl>
    );
}

type Column<T> = {
    label: string;
    render: (row: T) => ReactNode;
    className?: string;
};

/**
 * Tabel sederhana dengan pesan kosong. Bila area konten sempit (HP, tablet, laptop dengan sidebar) tiap baris tampil sebagai kartu
 * label–nilai, sehingga tidak perlu digeser ke samping; kolom tanpa label (aksi) ada di kaki kartu.
 */
export function DataTable<T>({ rows, columns, rowKey, emptyText = 'Belum ada data.' }: { rows: T[]; columns: Column<T>[]; rowKey: (row: T) => string | number; emptyText?: string }) {
    const fields = columns.filter((column) => column.label);
    const actions = columns.filter((column) => !column.label);

    return (
        <div className="@container">
            <div className="space-y-2 @3xl:hidden">
                {rows.length === 0 ? (
                    <p className="py-10 text-center text-sm text-slate-500">{emptyText}</p>
                ) : (
                    rows.map((row) => (
                        <div key={rowKey(row)} className="rounded-xl border border-line p-3 text-sm">
                            <dl className="grid grid-cols-2 gap-x-3 gap-y-2 @lg:grid-cols-3">
                                {fields.map((column, index) => (
                                    <div key={column.label} className={cn('min-w-0', index === 0 && 'col-span-full')}>
                                        <dt className="text-[10px] font-semibold tracking-wide text-slate-400 uppercase">{column.label}</dt>
                                        <dd className="mt-0.5 break-words text-slate-700">{column.render(row)}</dd>
                                    </div>
                                ))}
                            </dl>
                            {actions.length > 0 && (
                                <div className="mt-2 flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-2">
                                    {actions.map((column, index) => (
                                        <span key={index}>{column.render(row)}</span>
                                    ))}
                                </div>
                            )}
                        </div>
                    ))
                )}
            </div>

            <DataTableDesktop rows={rows} columns={columns} rowKey={rowKey} emptyText={emptyText} />
        </div>
    );
}

function DataTableDesktop<T>({ rows, columns, rowKey, emptyText }: { rows: T[]; columns: Column<T>[]; rowKey: (row: T) => string | number; emptyText: string }) {
    return (
        <div className="hidden overflow-x-auto @3xl:block">
            <table className="w-full min-w-[640px] text-left text-sm">
                <thead>
                    <tr className="border-b border-line text-xs tracking-wide text-slate-500 uppercase">
                        {columns.map((column) => (
                            <th key={column.label} className={cn('px-3 py-3 font-semibold', column.className)}>
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {rows.length === 0 ? (
                        <tr>
                            <td colSpan={columns.length} className="px-3 py-10 text-center text-slate-500">
                                {emptyText}
                            </td>
                        </tr>
                    ) : (
                        rows.map((row) => (
                            <tr key={rowKey(row)} className="hover:bg-slate-50/60">
                                {columns.map((column) => (
                                    <td key={column.label} className={cn('px-3 py-3 align-top text-slate-700', column.className)}>
                                        {column.render(row)}
                                    </td>
                                ))}
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}

/** Navigasi halaman; filter yang sedang aktif tetap dipertahankan. */
export function Pagination({ meta, filters }: { meta: PaginationMeta; filters: Record<string, string> }) {
    if (meta.totalPages <= 1) {
        return <p className="mt-4 text-xs text-slate-500">Total {meta.total} data</p>;
    }

    const goTo = (page: number) => router.get(window.location.pathname, { ...filters, page }, { preserveState: true, preserveScroll: true });

    return (
        <div className="mt-4 flex items-center justify-between gap-3 text-sm">
            <p className="text-xs text-slate-500">
                Halaman {meta.page} dari {meta.totalPages} · Total {meta.total} data
            </p>
            <div className="flex gap-2">
                <button type="button" disabled={meta.page <= 1} onClick={() => goTo(meta.page - 1)} className="rounded-lg border border-slate-200 p-2 disabled:opacity-40" aria-label="Halaman sebelumnya">
                    <ChevronLeft size={16} />
                </button>
                <button type="button" disabled={meta.page >= meta.totalPages} onClick={() => goTo(meta.page + 1)} className="rounded-lg border border-slate-200 p-2 disabled:opacity-40" aria-label="Halaman berikutnya">
                    <ChevronRight size={16} />
                </button>
            </div>
        </div>
    );
}

/** Link kecil untuk aksi baris tabel. */
export function RowLink({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Link href={href} className="font-semibold text-primary hover:underline">
            {children}
        </Link>
    );
}
