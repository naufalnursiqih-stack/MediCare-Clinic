import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';

import FilterBar from '@/components/cms/filter-bar';
import StatusSelect from '@/components/cms/status-select';
import { DataTable, Pagination, Panel, RowLink, StatusBadge } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass, canManage } from '@/lib/cms';
import type { Company, Paginated } from '@/types/api';

type CompanyIndexProps = {
    companies: Paginated<Company>;
    filters: Record<string, string>;
};

export default function CompanyIndex({ companies, filters }: CompanyIndexProps) {
    const isManager = canManage(usePage().props.auth.cms?.role);

    return (
        <CmsLayout
            title="Perusahaan"
            description="Perusahaan mitra, status kerja sama, dan paket MCU perusahaan"
            actions={
                isManager && (
                    <Link href="/cms/companies/create" className={buttonClass.primary}>
                        <Plus size={17} />
                        Tambah Perusahaan
                    </Link>
                )
            }
        >
            <Panel>
                <FilterBar
                    filters={filters}
                    searchPlaceholder="Cari kode atau nama perusahaan"
                    selects={[
                        {
                            name: 'status',
                            label: 'Semua status',
                            options: [
                                { value: 'ACTIVE', label: 'Aktif' },
                                { value: 'INACTIVE', label: 'Nonaktif' },
                                { value: 'EXPIRED', label: 'Kedaluwarsa' },
                            ],
                        },
                        {
                            name: 'cooperationType',
                            label: 'Semua kerja sama',
                            options: [
                                { value: 'MOU', label: 'MOU' },
                                { value: 'NON_MOU', label: 'Non-MOU' },
                            ],
                        },
                    ]}
                />

                <DataTable
                    rows={companies.items}
                    rowKey={(row) => row.id}
                    columns={[
                        { label: 'Kode', render: (row) => <span className="font-mono text-xs">{row.code}</span> },
                        {
                            label: 'Nama',
                            render: (row) => (
                                <span>
                                    <span className="font-semibold text-navy">{row.name}</span>
                                    <span className="block text-xs text-slate-400">{row.contactEmail}</span>
                                </span>
                            ),
                        },
                        { label: 'Kerja Sama', render: (row) => <StatusBadge value={row.cooperationType} /> },
                        { label: 'PIC', render: (row) => row.picName ?? '-' },
                        {
                            label: 'Status',
                            render: (row) => (
                                <StatusSelect url={`/cms/companies/${row.id}/status`} value={row.status ?? 'ACTIVE'} options={['ACTIVE', 'INACTIVE', 'EXPIRED']} disabled={!isManager} />
                            ),
                        },
                        { label: '', render: (row) => <RowLink href={`/cms/companies/${row.id}`}>Detail</RowLink> },
                    ]}
                />

                <Pagination meta={companies.meta} filters={filters} />
            </Panel>
        </CmsLayout>
    );
}
