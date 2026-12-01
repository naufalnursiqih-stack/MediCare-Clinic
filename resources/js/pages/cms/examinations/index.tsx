import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';

import FilterBar from '@/components/cms/filter-bar';
import StatusSelect from '@/components/cms/status-select';
import { DataTable, Pagination, Panel, RowLink } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass, canManage } from '@/lib/cms';
import { formatCurrency } from '@/lib/utils';
import type { CategoryOption, Examination, Paginated } from '@/types/api';

type ExaminationIndexProps = {
    examinations: Paginated<Examination>;
    filters: Record<string, string>;
    categories?: CategoryOption[];
};

export default function ExaminationIndex({ examinations, filters, categories }: ExaminationIndexProps) {
    const isManager = canManage(usePage().props.auth.cms?.role);

    return (
        <CmsLayout
            title="Item Pemeriksaan"
            description="Master penunjang medis dan item pemeriksaan"
            actions={
                isManager && (
                    <Link href="/cms/examinations/create" className={buttonClass.primary}>
                        <Plus size={17} />
                        Tambah Item
                    </Link>
                )
            }
        >
            <Panel>
                <FilterBar
                    filters={filters}
                    searchPlaceholder="Cari kode atau nama pemeriksaan"
                    selects={[
                        {
                            name: 'status',
                            label: 'Semua status',
                            options: [
                                { value: 'ACTIVE', label: 'Aktif' },
                                { value: 'INACTIVE', label: 'Nonaktif' },
                            ],
                        },
                        {
                            name: 'categoryId',
                            label: categories ? 'Semua kategori' : 'Memuat kategori...',
                            options: (categories ?? []).map((category) => ({
                                value: String(category.id),
                                label: `${category.unitName} — ${category.name}`,
                            })),
                        },
                        {
                            name: 'sortBy',
                            label: 'Urutkan',
                            options: [
                                { value: 'sortOrder', label: 'Urutan' },
                                { value: 'code', label: 'Kode' },
                                { value: 'name', label: 'Nama' },
                                { value: 'createdAt', label: 'Terbaru dibuat' },
                            ],
                        },
                    ]}
                />

                <DataTable
                    rows={examinations.items}
                    rowKey={(row) => row.id}
                    columns={[
                        { label: 'Kode', render: (row) => <span className="font-mono text-xs">{row.code}</span> },
                        { label: 'Nama', render: (row) => <span className="font-semibold text-navy">{row.name}</span> },
                        {
                            label: 'Kategori',
                            render: (row) => (
                                <span>
                                    {row.category?.name ?? '-'}
                                    {row.category?.unit && <span className="block text-xs text-slate-400">{row.category.unit.name}</span>}
                                </span>
                            ),
                        },
                        { label: 'Satuan / Rujukan', render: (row) => [row.unit, row.referenceRange].filter(Boolean).join(' · ') || '-' },
                        { label: 'Harga Dasar', render: (row) => formatCurrency(row.basePrice) },
                        {
                            label: 'Status',
                            render: (row) => (
                                <StatusSelect url={`/cms/examinations/${row.id}/status`} value={row.status} options={['ACTIVE', 'INACTIVE']} disabled={!isManager} />
                            ),
                        },
                        { label: '', render: (row) => isManager && <RowLink href={`/cms/examinations/${row.id}/edit`}>Ubah</RowLink> },
                    ]}
                />

                <Pagination meta={examinations.meta} filters={filters} />
            </Panel>
        </CmsLayout>
    );
}
