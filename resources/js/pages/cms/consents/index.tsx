import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';

import StatusSelect from '@/components/cms/status-select';
import { DataTable, Panel, RowLink } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatDateTime } from '@/lib/utils';

export type ConsentTemplateRow = {
    id: number;
    key: string;
    version: number;
    purposes: ('MCU' | 'GENERAL')[];
    companyIds: number[];
    isRequired: boolean;
    frequency: 'EVERY_VISIT' | 'YEARLY';
    sortOrder: number;
    content: {
        label?: string | null;
        pageTitle: string;
        documentTitle: string;
        letterTitle?: string | null;
        shortTitle: string;
        summary: string;
        intro?: string | null;
        preamble?: string | null;
        clauses: string[];
        numbered: boolean;
        closing?: string | null;
        note?: string | null;
    };
    status: 'ACTIVE' | 'INACTIVE';
    createdBy: string | null;
    updatedAt: string;
    signedCount?: number;
};

const purposeLabels = { MCU: 'MCU', GENERAL: 'Pelayanan Umum' } as const;

/**
 * Master Consent: dokumen persetujuan pasien. Mengubah isi membuat versi baru;
 * persetujuan yang sudah ditandatangani tetap merujuk versi lama.
 */
export default function ConsentTemplateIndex({ templates, companies }: { templates: ConsentTemplateRow[]; companies?: { id: number; name: string }[] }) {
    const companyName = (id: number) => companies?.find((company) => company.id === id)?.name ?? `Perusahaan #${id}`;

    return (
        <CmsLayout
            title="Master Consent"
            description="Dokumen persetujuan yang ditandatangani pasien di portal atau di meja Front Office. Setiap perubahan isi menjadi versi baru."
            actions={
                <Link href="/cms/consent/tambah" className={buttonClass.primary}>
                    <Plus size={17} />
                    Tambah Dokumen
                </Link>
            }
        >
            <Panel>
                <DataTable
                    rows={templates}
                    rowKey={(row) => row.key}
                    emptyText="Belum ada dokumen persetujuan."
                    columns={[
                        {
                            label: 'Dokumen',
                            render: (row) => (
                                <span>
                                    <span className="font-semibold text-navy">{row.content.shortTitle}</span>
                                    <span className="block font-mono text-xs text-slate-400">
                                        {row.key} · versi {row.version}
                                    </span>
                                </span>
                            ),
                        },
                        { label: 'Berlaku untuk', render: (row) => row.purposes.map((purpose) => purposeLabels[purpose]).join(', ') },
                        { label: 'Perusahaan', render: (row) => (row.companyIds.length === 0 ? 'Semua' : row.companyIds.map(companyName).join(', ')) },
                        { label: 'Frekuensi', render: (row) => (row.frequency === 'YEARLY' ? 'Sekali setahun' : 'Setiap kunjungan') },
                        { label: 'Ditandatangani', render: (row) => `${row.signedCount ?? 0}×` },
                        { label: 'Diubah', render: (row) => `${formatDateTime(row.updatedAt)}${row.createdBy ? ` · ${row.createdBy}` : ''}` },
                        { label: 'Status', render: (row) => <StatusSelect url={`/cms/consent/${row.key}/status`} value={row.status} options={['ACTIVE', 'INACTIVE']} /> },
                        { label: '', render: (row) => <RowLink href={`/cms/consent/${row.key}/ubah`}>Ubah</RowLink> },
                    ]}
                />
            </Panel>
        </CmsLayout>
    );
}
