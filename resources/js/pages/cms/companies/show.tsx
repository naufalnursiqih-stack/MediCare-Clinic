import { Link, router, usePage } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';

import StatusSelect from '@/components/cms/status-select';
import { DetailList, Panel, StatusBadge } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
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

/** Ubah respons GET companies/{id}/mcu-packages menjadi baris tampilan. */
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

/** Nilai dari backend ditampilkan sebagai teks; objek/daftar tidak dirender langsung agar halaman tidak gagal. */
function text(value: unknown, fallback = '-'): string {
    if (value === undefined || value === null || value === '') return fallback;
    return typeof value === 'object' ? fallback : String(value);
}

export default function CompanyShow({ company, companyPackages: rawCompanyPackages, availablePackages: rawAvailablePackages }: CompanyShowProps) {
    // Backend kadang mengirim daftar terbungkus objek ({ items: [...] }); halaman tidak boleh gagal karenanya.
    const companyPackages = toList<CompanyPackage>(rawCompanyPackages);
    const availablePackages = rawAvailablePackages === undefined ? undefined : toList<McuPackage>(rawAvailablePackages);
    const role = usePage().props.auth.cms?.role;
    // FO-5: FO boleh membuat; mengubah/menghapus/status/harga kontrak tetap Super User.
    const isSuperUser = role === 'SUPER_ADMIN';
    const [isDeleting, setIsDeleting] = useState(false);

    function deleteCompany() {
        if (!window.confirm(`Hapus perusahaan "${company.name}"?

Perusahaan dinonaktifkan dan tidak bisa dipilih lagi saat pendaftaran maupun penagihan. Kunjungan & invoice yang sudah ada tidak berubah. Perusahaan yang masih punya invoice belum lunas tidak bisa dihapus.`)) {
            return;
        }

        router.delete(`/cms/companies/${company.id}`, {
            onStart: () => setIsDeleting(true),
            onFinish: () => setIsDeleting(false),
        });
    }
    const rows = companyPackages.map(toRow);

    const packageName = (id: string) => {
        const fromList = availablePackages?.find((item) => String(item.id) === id);
        const fromCompany = companyPackages.find((item) => toRow(item).mcuPackageId === id);
        const fallback = fromCompany?.mcuPackage ?? fromCompany?.package ?? fromCompany;

        return fromList ?? fallback;
    };

    return (
        <CmsLayout
            title={company.name}
            description={`Kode ${company.code}`}
            actions={
                <>
                    <Link href="/cms/companies" className={buttonClass.secondary}>
                        Kembali
                    </Link>
                    {isSuperUser && (
                        <>
                            <button type="button" onClick={deleteCompany} disabled={isDeleting} className={buttonClass.danger}>
                                <Trash2 size={16} />
                                {isDeleting ? 'Menghapus...' : 'Hapus'}
                            </button>
                            <Link href={`/cms/companies/${company.id}/edit`} className={buttonClass.primary}>
                                <Pencil size={16} />
                                Ubah
                            </Link>
                        </>
                    )}
                </>
            }
        >
            <div className="space-y-6">
                <Panel title="Profil Perusahaan">
                    <DetailList
                        items={[
                            ['Alamat', text(company.address)],
                            ['Telepon', text(company.phone)],
                            ['Email kontak', text(company.contactEmail)],
                            ['PIC', [text(company.picName, ''), text(company.picPhone, '')].filter(Boolean).join(' · ') || '-'],
                            ['Kerja sama', <StatusBadge key="type" value={company.cooperationType} />],
                            ['Nomor kontrak', text(company.contractNumber)],
                            ['Periode', company.cooperationStartDate ? `${formatLongDate(company.cooperationStartDate)} – ${formatLongDate(company.cooperationEndDate ?? undefined)}` : '-'],
                            [
                                'Status',
                                <StatusSelect
                                    key="status"
                                    url={`/cms/companies/${company.id}/status`}
                                    value={company.status ?? 'ACTIVE'}
                                    options={['ACTIVE', 'INACTIVE', 'EXPIRED']}
                                    disabled={!isSuperUser}
                                />,
                            ],
                            ['Jumlah karyawan', text(company.employeesCount)],
                            ['Paket MCU terpasang', text(company.mcuPackagesCount ?? companyPackages.length)],
                            ['Catatan', text(company.cooperationNotes)],
                        ]}
                    />
                </Panel>

                {/* Paket perusahaan hanya ditampilkan. Pemasangannya lewat Paket MCU → "Paket untuk", agar satu jalur saja. */}
                <Panel
                    title="Paket MCU Perusahaan"
                    actions={
                        isSuperUser && (
                            <Link href="/cms/mcu-packages" className={buttonClass.secondary}>
                                Atur di Paket MCU
                            </Link>
                        )
                    }
                >
                    {rows.length === 0 ? (
                        <p className="text-sm text-slate-500">
                            Belum ada paket MCU untuk perusahaan ini. Buat atau ubah paket di menu Paket MCU, lalu pilih perusahaan ini pada "Paket untuk".
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-left text-xs text-slate-500">
                                    <tr>
                                        <th className="py-2 pr-4 font-medium">Paket</th>
                                        <th className="py-2 pr-4 font-medium">Harga khusus</th>
                                        <th className="py-2 pr-4 font-medium">Kode alias</th>
                                        <th className="py-2 pr-4 font-medium">Status</th>
                                        <th className="py-2 pr-4 font-medium">Berlaku</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {rows.map((row, index) => {
                                        const selected = packageName(row.mcuPackageId);

                                        return (
                                            <tr key={`${row.mcuPackageId}-${index}`}>
                                                <td className="py-2 pr-4">
                                                    {row.mcuPackageId ? (
                                                        <Link href={`/cms/mcu-packages/${row.mcuPackageId}`} className="font-semibold text-primary hover:underline">
                                                            {[text(selected?.code, ''), text(selected?.name, `Paket #${row.mcuPackageId}`)].filter(Boolean).join(' — ')}
                                                        </Link>
                                                    ) : (
                                                        '-'
                                                    )}
                                                </td>
                                                <td className="py-2 pr-4">{row.customPrice !== '' ? formatCurrency(Number(row.customPrice)) : 'Harga paket'}</td>
                                                <td className="py-2 pr-4">{row.packageCodeAlias || '-'}</td>
                                                <td className="py-2 pr-4">
                                                    <StatusBadge value={row.status} />
                                                </td>
                                                <td className="py-2 pr-4">
                                                    {row.effectiveFrom || row.effectiveUntil
                                                        ? `${row.effectiveFrom ? formatLongDate(row.effectiveFrom) : '…'} – ${row.effectiveUntil ? formatLongDate(row.effectiveUntil) : '…'}`
                                                        : 'Tanpa batas'}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Panel>
            </div>
        </CmsLayout>
    );
}

function toList<T>(value: unknown): T[] {
    if (Array.isArray(value)) return value as T[];
    const items = (value as { items?: unknown } | null)?.items;

    return Array.isArray(items) ? (items as T[]) : [];
}
