import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';

import FilterBar from '@/components/cms/filter-bar';
import StatusSelect from '@/components/cms/status-select';
import { DataTable, Pagination, Panel, RowLink } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass, canManage } from '@/lib/cms';
import { formatCurrency } from '@/lib/utils';
import type { McuPackage, Paginated } from '@/types/api';

type McuPackageIndexProps = {
    packages: Paginated<McuPackage>;
    filters: Record<string, string>;
};

export default function McuPackageIndex({ packages, filters }: McuPackageIndexProps) {
    const isManager = canManage(usePage().props.auth.cms?.role);

    return (
        <CmsLayout
            title="Paket MCU"
            description="Paket pemeriksaan, checklist item, harga, dan versi"
            actions={
                isManager && (
                    <Link href="/cms/mcu-packages/create" className={buttonClass.primary}>
                        <Plus size={17} />
                        Buat Paket
                    </Link>
                )
            }
        >
            <Panel>
                <FilterBar
                    filters={filters}
                    searchPlaceholder="Cari kode atau nama paket"
                    selects={[
                        {
                            name: 'status',
                            label: 'Semua status',
                            options: [
                                { value: 'DRAFT', label: 'Draf' },
                                { value: 'ACTIVE', label: 'Aktif' },
                                { value: 'INACTIVE', label: 'Nonaktif' },
                            ],
                        },
                    ]}
                />

                <DataTable
                    rows={packages.items}
                    rowKey={(row) => row.id}
                    columns={[
                        { label: 'Kode', render: (row) => <span className="font-mono text-xs">{row.code}</span> },
                        { label: 'Nama Paket', render: (row) => <span className="font-semibold text-navy">{row.name}</span> },
                        { label: 'Harga', render: (row) => formatCurrency(row.price) },
                        { label: 'Item', render: (row) => row.examinationsCount ?? '-' },
                        { label: 'Versi', render: (row) => (row.version ? `v${row.version}` : '-') },
                        {
                            label: 'Status',
                            render: (row) => (
                                <StatusSelect url={`/cms/mcu-packages/${row.id}/status`} value={row.status} options={['DRAFT', 'ACTIVE', 'INACTIVE']} disabled={!isManager} />
                            ),
                        },
                        { label: '', render: (row) => <RowLink href={`/cms/mcu-packages/${row.id}`}>Detail</RowLink> },
                    ]}
                />

                <Pagination meta={packages.meta} filters={filters} />
            </Panel>
        </CmsLayout>
    );
}
