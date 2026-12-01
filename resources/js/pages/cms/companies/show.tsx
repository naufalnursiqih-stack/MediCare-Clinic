import { Link, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';

import StatusSelect from '@/components/cms/status-select';
import { DetailList, Panel, StatusBadge } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass, canManage } from '@/lib/cms';
import { formatCurrency, formatLongDate } from '@/lib/utils';
import type { Company, CompanyPackage, McuPackage } from '@/types/api';

type CompanyShowProps = {
    company: Company;
    companyPackages: CompanyPackage[];
    availablePackages?: McuPackage[];
};

type PackageRow = {
    mcuPackageId: string;
    customPrice: string;
    packageCodeAlias: string;
    status: 'ACTIVE' | 'INACTIVE';
    effectiveFrom: string;
    effectiveUntil: string;
};

/** Ubah respons GET companies/{id}/mcu-packages menjadi baris form. */
function toRow(item: CompanyPackage): PackageRow {
    const packageId = item.mcuPackageId ?? item.mcuPackage?.id ?? item.package?.id ?? item.id;

    return {
        mcuPackageId: packageId ? String(packageId) : '',
        customPrice: item.customPrice != null ? String(item.customPrice) : '',
        packageCodeAlias: item.packageCodeAlias ?? '',
        status: item.status ?? 'ACTIVE',
        effectiveFrom: item.effectiveFrom?.slice(0, 10) ?? '',
        effectiveUntil: item.effectiveUntil?.slice(0, 10) ?? '',
    };
}

export default function CompanyShow({ company, companyPackages, availablePackages }: CompanyShowProps) {
    const isManager = canManage(usePage().props.auth.cms?.role);
    const form = useForm<{ packages: PackageRow[] }>({ packages: companyPackages.map(toRow) });

    const packageName = (id: string) => {
        const fromList = availablePackages?.find((item) => String(item.id) === id);
        const fromCompany = companyPackages.find((item) => toRow(item).mcuPackageId === id);
        const fallback = fromCompany?.mcuPackage ?? fromCompany?.package ?? fromCompany;

        return fromList ?? fallback;
    };

    function updateRow(index: number, changes: Partial<PackageRow>) {
        form.setData('packages', form.data.packages.map((row, rowIndex) => (rowIndex === index ? { ...row, ...changes } : row)));
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.transform((data) => ({
            packages: data.packages
                .filter((row) => row.mcuPackageId)
                .map((row) => ({
                    mcuPackageId: Number(row.mcuPackageId),
                    customPrice: row.customPrice === '' ? null : Number(row.customPrice),
                    packageCodeAlias: row.packageCodeAlias || null,
                    status: row.status,
                    effectiveFrom: row.effectiveFrom || null,
                    effectiveUntil: row.effectiveUntil || null,
                })),
        }));
        form.put(`/cms/companies/${company.id}/mcu-packages`, { preserveScroll: true });
    }

    return (
        <CmsLayout
            title={company.name}
            description={`Kode ${company.code}`}
            actions={
                <>
                    <Link href="/cms/companies" className={buttonClass.secondary}>
                        Kembali
                    </Link>
                    {isManager && (
                        <Link href={`/cms/companies/${company.id}/edit`} className={buttonClass.primary}>
                            <Pencil size={16} />
                            Ubah
                        </Link>
                    )}
                </>
            }
        >
            <div className="space-y-6">
                <Panel title="Profil Perusahaan">
                    <DetailList
                        items={[
                            ['Alamat', company.address],
                            ['Telepon', company.phone],
                            ['Email kontak', company.contactEmail],
                            ['PIC', [company.picName, company.picPhone].filter(Boolean).join(' · ')],
                            ['Kerja sama', <StatusBadge key="type" value={company.cooperationType} />],
                            ['Nomor kontrak', company.contractNumber],
                            ['Periode', company.cooperationStartDate ? `${formatLongDate(company.cooperationStartDate)} – ${formatLongDate(company.cooperationEndDate ?? undefined)}` : '-'],
                            [
                                'Status',
                                <StatusSelect
                                    key="status"
                                    url={`/cms/companies/${company.id}/status`}
                                    value={company.status ?? 'ACTIVE'}
                                    options={['ACTIVE', 'INACTIVE', 'EXPIRED']}
                                    disabled={!isManager}
                                />,
                            ],
                            ['Jumlah karyawan', company.employeesCount],
                            ['Paket MCU terpasang', company.mcuPackagesCount ?? companyPackages.length],
                            ['Catatan', company.cooperationNotes],
                        ]}
                    />
                </Panel>

                <form onSubmit={handleSubmit}>
                    <Panel
                        title="Paket MCU Perusahaan"
                        actions={
                            isManager && (
                                <button
                                    type="button"
                                    className={buttonClass.secondary}
                                    onClick={() =>
                                        form.setData('packages', [
                                            ...form.data.packages,
                                            { mcuPackageId: '', customPrice: '', packageCodeAlias: '', status: 'ACTIVE', effectiveFrom: '', effectiveUntil: '' },
                                        ])
                                    }
                                >
                                    <Plus size={16} />
                                    Tambah Paket
                                </button>
                            )
                        }
                    >
                        {form.data.packages.length === 0 ? (
                            <p className="text-sm text-slate-500">Belum ada paket MCU untuk perusahaan ini.</p>
                        ) : (
                            <div className="space-y-3">
                                {form.data.packages.map((row, index) => {
                                    const selected = packageName(row.mcuPackageId);
                                    const rowError = (field: keyof PackageRow) => form.errors[`packages.${index}.${field}` as keyof typeof form.errors];

                                    return (
                                        <div key={index} className="grid gap-3 rounded-xl border border-line p-4 lg:grid-cols-[2fr_1fr_1fr_1fr_1fr_1fr_auto]">
                                            <label className="text-xs text-slate-500">
                                                Paket
                                                <select
                                                    value={row.mcuPackageId}
                                                    disabled={!isManager}
                                                    onChange={(event) => updateRow(index, { mcuPackageId: event.target.value })}
                                                    className={inputClass(rowError('mcuPackageId'), 'mt-1')}
                                                >
                                                    <option value="">{availablePackages ? 'Pilih paket' : 'Memuat paket...'}</option>
                                                    {row.mcuPackageId && !availablePackages?.some((item) => String(item.id) === row.mcuPackageId) && (
                                                        <option value={row.mcuPackageId}>{selected?.name ?? `Paket #${row.mcuPackageId}`}</option>
                                                    )}
                                                    {availablePackages?.map((item) => (
                                                        <option key={item.id} value={item.id}>
                                                            {item.code} — {item.name} ({formatCurrency(item.price)})
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                            <label className="text-xs text-slate-500">
                                                Harga khusus
                                                <input type="number" min={0} disabled={!isManager} value={row.customPrice} onChange={(event) => updateRow(index, { customPrice: event.target.value })} className={inputClass(rowError('customPrice'), 'mt-1')} />
                                            </label>
                                            <label className="text-xs text-slate-500">
                                                Kode alias
                                                <input disabled={!isManager} value={row.packageCodeAlias} onChange={(event) => updateRow(index, { packageCodeAlias: event.target.value })} className={inputClass(rowError('packageCodeAlias'), 'mt-1')} />
                                            </label>
                                            <label className="text-xs text-slate-500">
                                                Status
                                                <select disabled={!isManager} value={row.status} onChange={(event) => updateRow(index, { status: event.target.value as PackageRow['status'] })} className={inputClass(undefined, 'mt-1')}>
                                                    <option value="ACTIVE">Aktif</option>
                                                    <option value="INACTIVE">Nonaktif</option>
                                                </select>
                                            </label>
                                            <label className="text-xs text-slate-500">
                                                Berlaku dari
                                                <input type="date" disabled={!isManager} value={row.effectiveFrom} onChange={(event) => updateRow(index, { effectiveFrom: event.target.value })} className={inputClass(rowError('effectiveFrom'), 'mt-1')} />
                                            </label>
                                            <label className="text-xs text-slate-500">
                                                Berlaku sampai
                                                <input type="date" disabled={!isManager} value={row.effectiveUntil} onChange={(event) => updateRow(index, { effectiveUntil: event.target.value })} className={inputClass(rowError('effectiveUntil'), 'mt-1')} />
                                            </label>
                                            {isManager && (
                                                <button
                                                    type="button"
                                                    onClick={() => form.setData('packages', form.data.packages.filter((_, rowIndex) => rowIndex !== index))}
                                                    className="self-end rounded-lg p-3 text-slate-400 transition hover:bg-red-50 hover:text-red-600"
                                                    aria-label="Hapus paket"
                                                >
                                                    <Trash2 size={17} />
                                                </button>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}

                        {isManager && (
                            <button type="submit" disabled={form.processing || !form.isDirty} className={`${buttonClass.primary} mt-5`}>
                                {form.processing ? 'Menyimpan...' : 'Simpan Paket Perusahaan'}
                            </button>
                        )}
                    </Panel>
                </form>
            </div>
        </CmsLayout>
    );
}
