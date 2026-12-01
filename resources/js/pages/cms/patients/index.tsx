import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';

import FilterBar from '@/components/cms/filter-bar';
import { DataTable, Pagination, Panel, RowLink } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass, canManage } from '@/lib/cms';
import type { Company, Paginated, Patient } from '@/types/api';

type PatientIndexProps = {
    patients: Paginated<Patient>;
    filters: Record<string, string>;
    companies?: Company[];
};

export default function PatientIndex({ patients, filters, companies }: PatientIndexProps) {
    const isManager = canManage(usePage().props.auth.cms?.role);

    return (
        <CmsLayout
            title="Pasien"
            description="Master data pasien Klinik Sagraha Husada"
            actions={
                isManager && (
                    <Link href="/cms/patients/create" className={buttonClass.primary}>
                        <Plus size={17} />
                        Tambah Pasien
                    </Link>
                )
            }
        >
            <Panel>
                <FilterBar
                    filters={filters}
                    searchPlaceholder="Cari nama, NIK, No. RM, atau nomor HP"
                    selects={[
                        {
                            name: 'companyId',
                            label: companies ? 'Semua perusahaan' : 'Memuat perusahaan...',
                            options: (companies ?? []).map((company) => ({ value: String(company.id), label: company.name })),
                        },
                    ]}
                />

                <DataTable
                    rows={patients.items}
                    rowKey={(row) => row.id}
                    columns={[
                        { label: 'No. RM', render: (row) => <span className="font-mono text-xs">{row.medicalRecordNumber ?? '-'}</span> },
                        {
                            label: 'Nama',
                            render: (row) => (
                                <span>
                                    <span className="font-semibold text-navy">{row.fullName}</span>
                                    <span className="block text-xs text-slate-400">NIK {row.nik}</span>
                                </span>
                            ),
                        },
                        { label: 'Telepon', render: (row) => row.phone ?? '-' },
                        {
                            label: 'Perusahaan',
                            render: (row) => (
                                <span>
                                    {row.currentEmployment?.companyName ?? '-'}
                                    {row.currentEmployment?.position && <span className="block text-xs text-slate-400">{row.currentEmployment.position}</span>}
                                </span>
                            ),
                        },
                        {
                            label: 'Akun',
                            render: (row) =>
                                row.account ? (row.account.emailVerified ? 'Terverifikasi' : 'Belum verifikasi') : 'Tanpa akun',
                        },
                        { label: '', render: (row) => <RowLink href={`/cms/patients/${row.id}`}>Detail</RowLink> },
                    ]}
                />

                <Pagination meta={patients.meta} filters={filters} />
            </Panel>
        </CmsLayout>
    );
}
