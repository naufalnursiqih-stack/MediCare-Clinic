import { Link, usePage } from '@inertiajs/react';
import { Pencil } from 'lucide-react';

import ExaminationChecklist from '@/components/cms/examination-checklist';
import StatusSelect from '@/components/cms/status-select';
import { DetailList, Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass, canManage } from '@/lib/cms';
import { formatCurrency, formatDateTime } from '@/lib/utils';
import type { ExaminationTreeUnit, McuPackage, PriceHistory } from '@/types/api';

type McuPackageShowProps = {
    package: McuPackage;
    tree?: ExaminationTreeUnit[];
    priceHistories?: PriceHistory[] | null;
};

/** Ambil nilai pertama yang ada dari beberapa kemungkinan nama key. */
function pick(row: PriceHistory, keys: string[]): unknown {
    return keys.map((key) => row[key]).find((value) => value !== undefined && value !== null);
}

export default function McuPackageShow({ package: mcuPackage, tree, priceHistories }: McuPackageShowProps) {
    const isManager = canManage(usePage().props.auth.cms?.role);
    const checkedTree = (tree ?? [])
        .map((unit) => ({
            ...unit,
            categories: unit.categories
                .map((category) => ({ ...category, items: category.items.filter((item) => item.checked) }))
                .filter((category) => category.items.length > 0),
        }))
        .filter((unit) => unit.categories.length > 0);
    const checkedIds = checkedTree.flatMap((unit) => unit.categories.flatMap((category) => category.items.map((item) => item.id)));

    return (
        <CmsLayout
            title={mcuPackage.name}
            description={`Kode ${mcuPackage.code}`}
            actions={
                <>
                    <Link href="/cms/mcu-packages" className={buttonClass.secondary}>
                        Kembali
                    </Link>
                    {isManager && (
                        <Link href={`/cms/mcu-packages/${mcuPackage.id}/edit`} className={buttonClass.primary}>
                            <Pencil size={16} />
                            Ubah
                        </Link>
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
                                    disabled={!isManager}
                                />,
                            ],
                            ['Jumlah item', mcuPackage.examinationsCount ?? (tree ? checkedIds.length : '-')],
                            ['Deskripsi', mcuPackage.description],
                        ]}
                    />
                </Panel>

                <Panel title={tree === undefined ? 'Item Pemeriksaan' : `Item Pemeriksaan (${checkedIds.length})`}>
                    {tree === undefined ? (
                        <div className="h-32 animate-pulse rounded-xl bg-slate-100" />
                    ) : (
                        <ExaminationChecklist tree={checkedTree} selectedIds={checkedIds} onChange={() => {}} readOnly />
                    )}
                </Panel>

                <Panel title="Riwayat Harga & Versi">
                    {priceHistories === undefined ? (
                        <div className="h-20 animate-pulse rounded-xl bg-slate-100" />
                    ) : !priceHistories || priceHistories.length === 0 ? (
                        <p className="text-sm text-slate-500">Belum ada riwayat perubahan harga.</p>
                    ) : (
                        <ul className="divide-y divide-slate-100 text-sm">
                            {priceHistories.map((row, index) => {
                                const oldPrice = pick(row, ['oldPrice', 'previousPrice', 'priceBefore']);
                                const newPrice = pick(row, ['newPrice', 'price', 'priceAfter']);

                                return (
                                    <li key={String(row.id ?? index)} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                        <div>
                                            <p className="font-semibold text-navy">
                                                Versi {String(pick(row, ['version', 'newVersion']) ?? '-')}
                                                {' · '}
                                                {oldPrice !== undefined && `${formatCurrency(oldPrice as number)} → `}
                                                {formatCurrency(newPrice as number)}
                                            </p>
                                            <p className="text-xs text-slate-500">{String(pick(row, ['changeReason', 'reason', 'notes']) ?? 'Tanpa keterangan')}</p>
                                        </div>
                                        <p className="text-xs text-slate-500">
                                            {formatDateTime(pick(row, ['changedAt', 'createdAt', 'effectiveFrom']) as string)}
                                        </p>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Panel>
            </div>
        </CmsLayout>
    );
}
