import { Link, router, usePage } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';

import ExaminationChecklist, { treeHasVisusItem } from '@/components/cms/examination-checklist';
import StatusSelect from '@/components/cms/status-select';
import { DetailList, Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatCurrency, formatDateTime } from '@/lib/utils';
import type { ExaminationTreeUnit, McuPackage, PriceHistory } from '@/types/api';
import type { PackageAddons } from '@/types/clinic';

import type { PriceChangeRow } from '../finance/price-history';
import { PriceDelta } from '../finance/prices';

type McuPackageShowProps = {
    package: McuPackage;
    tree?: ExaminationTreeUnit[];
    addons: PackageAddons;
    priceHistories?: PriceHistory[] | null;
    /** Perubahan harga paket & treadmill yang dicatat CMS (siapa yang mengubah). */
    priceChanges: PriceChangeRow[];
};

/** Ambil nilai pertama yang ada dari beberapa kemungkinan nama key. */
function pick(row: PriceHistory, keys: string[]): unknown {
    return keys.map((key) => row[key]).find((value) => value !== undefined && value !== null);
}

/** Nilai dari backend ditampilkan sebagai teks; objek/daftar tidak dirender langsung agar halaman tidak gagal. */
function text(value: unknown, fallback = '-'): string {
    if (value === undefined || value === null || value === '') return fallback;
    return typeof value === 'object' ? fallback : String(value);
}

export default function McuPackageShow({ package: mcuPackage, tree, addons, priceHistories, priceChanges }: McuPackageShowProps) {
    const role = usePage().props.auth.cms?.role;
    // FO-5: FO boleh membuat; mengubah/menghapus/status/harga kontrak tetap Super User.
    const isSuperUser = role === 'SUPER_ADMIN';
    const [isDeleting, setIsDeleting] = useState(false);

    function deletePackage() {
        if (!window.confirm(`Hapus paket "${mcuPackage.name}"?

Paket dinonaktifkan dan tidak bisa dipilih lagi saat pendaftaran maupun kontrak perusahaan. Kunjungan & invoice yang sudah memakai paket ini tidak berubah.`)) {
            return;
        }

        router.delete(`/cms/mcu-packages/${mcuPackage.id}`, {
            onStart: () => setIsDeleting(true),
            onFinish: () => setIsDeleting(false),
        });
    }
    const histories = Array.isArray(priceHistories) ? priceHistories : priceHistories === undefined ? undefined : [];
    const checkedTree = (tree ?? [])
        .map((unit) => ({
            ...unit,
            categories: (unit.categories ?? [])
                .map((category) => ({ ...category, items: (category.items ?? []).filter((item) => item.checked) }))
                .filter((category) => category.items.length > 0),
        }))
        .filter((unit) => unit.categories.length > 0);
    const checkedIds = checkedTree.flatMap((unit) => unit.categories.flatMap((category) => category.items.map((item) => item.id)));
    /** Visus dicentang di CMS (bukan item backend) ikut ditampilkan & dihitung di checklist. */
    const hasLocalVisus = addons.visusEnabled && tree !== undefined && !treeHasVisusItem(tree);
    const itemCount = checkedIds.length + (hasLocalVisus ? 1 : 0);

    return (
        <CmsLayout
            title={mcuPackage.name}
            description={`Kode ${mcuPackage.code}`}
            actions={
                <>
                    <Link href="/cms/mcu-packages" className={buttonClass.secondary}>
                        Kembali
                    </Link>
                    {isSuperUser && (
                        <>
                            <button type="button" onClick={deletePackage} disabled={isDeleting} className={buttonClass.danger}>
                                <Trash2 size={16} />
                                {isDeleting ? 'Menghapus...' : 'Hapus'}
                            </button>
                            <Link href={`/cms/mcu-packages/${mcuPackage.id}/edit`} className={buttonClass.primary}>
                                <Pencil size={16} />
                                Ubah
                            </Link>
                        </>
                    )}
                </>
            }
        >
            <div className="space-y-6">
                <Panel title="Informasi Paket">
                    <DetailList
                        items={[
                            ['Kode', mcuPackage.code],
                            ['Harga', formatCurrency(mcuPackage.price)],
                            ['Versi', mcuPackage.version ? `v${mcuPackage.version}` : '-'],
                            ['Berlaku mulai', formatDateTime(mcuPackage.effectiveFrom)],
                            [
                                'Status',
                                <StatusSelect
                                    key="status"
                                    url={`/cms/mcu-packages/${mcuPackage.id}/status`}
                                    value={mcuPackage.status}
                                    options={['DRAFT', 'ACTIVE', 'INACTIVE']}
                                    disabled={!isSuperUser}
                                />,
                            ],
                            ['Jumlah item', tree ? itemCount : (mcuPackage.examinationsCount ?? '-')],
                            ['Tambahan Treadmill', addons.treadmillEnabled ? formatCurrency(addons.treadmillPrice ?? 0) : 'Tidak tersedia'],
                            ['Paket untuk', addons.ownerCompanyId !== null ? `Khusus ${addons.ownerCompanyName ?? 'perusahaan'} (ID ${addons.ownerCompanyId})${addons.ownerArchived ? ' · perusahaan ini sudah dihapus, ubah ke perusahaan yang aktif' : ''}` : 'Umum (semua perusahaan)'],
                            ['Paket umum', addons.isGeneral ? 'Ya, ditawarkan ke pasien tanpa kontrak' : 'Tidak'],
                            ['Deskripsi', text(mcuPackage.description)],
                        ]}
                    />
                </Panel>

                <Panel title={tree === undefined ? 'Item Pemeriksaan' : `Item Pemeriksaan (${itemCount})`}>
                    {tree === undefined ? (
                        <div className="h-32 animate-pulse rounded-xl bg-slate-100" />
                    ) : (
                        <ExaminationChecklist
                            tree={checkedTree}
                            selectedIds={checkedIds}
                            onChange={() => {}}
                            readOnly
                            visus={hasLocalVisus ? { checked: true } : undefined}
                        />
                    )}
                </Panel>

                <Panel title="Riwayat Harga & Versi">
                    {histories === undefined ? (
                        <div className="h-20 animate-pulse rounded-xl bg-slate-100" />
                    ) : histories.length === 0 ? (
                        <p className="text-sm text-slate-500">Belum ada riwayat perubahan harga.</p>
                    ) : (
                        <ul className="divide-y divide-slate-100 text-sm">
                            {histories.map((row, index) => {
                                const oldPrice = pick(row, ['oldPrice', 'previousPrice', 'priceBefore']);
                                const newPrice = pick(row, ['newPrice', 'price', 'priceAfter']);

                                return (
                                    <li key={String(row.id ?? index)} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                        <div>
                                            <p className="font-semibold text-navy">
                                                Versi {text(pick(row, ['version', 'newVersion']))}
                                                {' · '}
                                                {oldPrice !== undefined && `${formatCurrency(oldPrice as number)} → `}
                                                {formatCurrency(newPrice as number)}
                                            </p>
                                            <p className="text-xs text-slate-500">{text(pick(row, ['changeReason', 'reason', 'notes']), 'Tanpa keterangan')}</p>
                                        </div>
                                        <p className="text-xs text-slate-500">
                                            {formatDateTime(text(pick(row, ['changedAt', 'createdAt', 'effectiveFrom']), ''))}
                                        </p>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Panel>

                <Panel title="Riwayat perubahan harga (petugas)">
                    {priceChanges.length === 0 ? (
                        <p className="text-sm text-slate-500">Belum ada perubahan harga yang dicatat CMS.</p>
                    ) : (
                        <ul className="divide-y divide-slate-100 text-sm">
                            {priceChanges.map((change) => (
                                <li key={change.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div className="min-w-0">
                                        <p className="font-semibold text-navy">{change.typeLabel}</p>
                                        <p className="text-xs text-slate-500">
                                            {change.changedBy ?? '-'} ({change.changedByRole ?? '-'}) · {formatDateTime(change.changedAt)}
                                            {change.reason ? ` · ${change.reason}` : ''}
                                        </p>
                                    </div>
                                    <PriceDelta oldPrice={change.oldPrice} newPrice={change.newPrice} />
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
        </CmsLayout>
    );
}
