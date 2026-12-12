import { Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';

import { EmptyState } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { cn, formatDateTime } from '@/lib/utils';

type ArchivedCompanyRow = {
    id: number;
    code: string | null;
    name: string | null;
    archivedBy: string | null;
    archivedAt: string | null;
    patients: number;
};

type ArchivedCompaniesProps = {
    companies: ArchivedCompanyRow[];
    activeCompanies: { id: number; name: string; code?: string | null }[];
};

/**
 * Perusahaan terhapus (Super User): pasien yang masih terhubung dirapikan agar tidak tertinggal
 * di perusahaan nonaktif (paket kontrak perusahaan aktif tidak muncul untuk mereka).
 */
export default function ArchivedCompanies({ companies, activeCompanies }: ArchivedCompaniesProps) {
    return (
        <CmsLayout
            title="Perusahaan terhapus"
            description="Backend belum bisa menghapus perusahaan secara permanen. Rapikan pasien yang masih terhubung agar pendaftaran memakai perusahaan yang aktif."
            actions={
                <Link href="/cms/companies" className={buttonClass.secondary}>
                    <ArrowLeft size={16} />
                    Perusahaan
                </Link>
            }
        >
            <Panel>
                {companies.length === 0 ? (
                    <EmptyState>Belum ada perusahaan yang dihapus.</EmptyState>
                ) : (
                    <ul className="divide-y divide-slate-100">
                        {companies.map((company) => (
                            <CompanyRow key={company.id} company={company} activeCompanies={activeCompanies} />
                        ))}
                    </ul>
                )}
            </Panel>
        </CmsLayout>
    );
}

function CompanyRow({ company, activeCompanies }: { company: ArchivedCompanyRow; activeCompanies: ArchivedCompaniesProps['activeCompanies'] }) {
    const [target, setTarget] = useState('');
    const [processing, setProcessing] = useState(false);

    function tidy(action: 'move' | 'general' | 'trash') {
        const messages = {
            move: `Pindahkan ${company.patients} pasien ke ${activeCompanies.find((item) => String(item.id) === target)?.name ?? 'perusahaan tujuan'}?`,
            general: `Jadikan ${company.patients} pasien sebagai pasien umum (tanpa perusahaan)?`,
            trash: `Pindahkan ${company.patients} pasien ke Sampah Pasien? Gunakan hanya untuk data uji.`,
        };

        if (!window.confirm(messages[action])) return;

        router.post(
            `/cms/perusahaan-terhapus/${company.id}/rapikan`,
            { action, target_company_id: action === 'move' ? target : null },
            { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) },
        );
    }

    return (
        <li className="flex flex-col gap-3 py-4">
            <div>
                <p className="font-semibold text-navy">
                    {company.name ?? `Perusahaan #${company.id}`}
                    <span className="ml-2 font-mono text-xs text-slate-500">
                        ID {company.id}
                        {company.code ? ` · ${company.code}` : ''}
                    </span>
                </p>
                <p className="text-xs text-slate-500">
                    Dihapus {company.archivedAt ? formatDateTime(company.archivedAt) : '-'} oleh {company.archivedBy ?? '-'} ·{' '}
                    <span className={cn('font-semibold', company.patients > 0 ? 'text-amber-700' : 'text-emerald-700')}>
                        {company.patients > 0 ? `${company.patients} pasien masih terhubung` : 'tidak ada pasien terhubung'}
                    </span>
                </p>
            </div>

            {company.patients > 0 && (
                <div className="flex flex-col gap-2 rounded-xl bg-slate-50 p-3 sm:flex-row sm:items-center">
                    <select value={target} onChange={(event) => setTarget(event.target.value)} className={cn(inputClass(undefined), 'sm:max-w-xs')}>
                        <option value="">Pilih perusahaan tujuan…</option>
                        {activeCompanies.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name} (ID {item.id})
                            </option>
                        ))}
                    </select>
                    <button type="button" disabled={!target || processing} onClick={() => tidy('move')} className={cn(buttonClass.primary, 'px-3 py-2')}>
                        Pindahkan pasien
                    </button>
                    <button type="button" disabled={processing} onClick={() => tidy('general')} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                        Jadikan pasien umum
                    </button>
                    <button type="button" disabled={processing} onClick={() => tidy('trash')} className={cn(buttonClass.danger, 'px-3 py-2')}>
                        Pindahkan ke Sampah
                    </button>
                </div>
            )}
        </li>
    );
}
