import { Link, router, useForm } from '@inertiajs/react';
import { Building2, History, Package, Pencil, Stethoscope } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, Segmented } from '@/components/cms/clinic-ui';
import { DataTable, Panel, StatusBadge } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import RupiahInput from '@/components/form/rupiah-input';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { cn, formatCurrency, formatDateTime } from '@/lib/utils';

import type { PriceChangeRow } from './price-history';

type PackagePrice = {
    id: number;
    code: string | null;
    name: string | null;
    price: number;
    status: string | null;
    treadmillEnabled: boolean;
    treadmillPrice: number | null;
};

type CompanyOption = { id: number; code: string | null; name: string | null };

type CompanyPackagePrice = {
    packageId: number;
    code: string | null;
    name: string | null;
    basePrice: number | null;
    customPrice: number | null;
    status: string;
};

type PricesProps = {
    consultationFee: number;
    companyId: number | null;
    packages?: PackagePrice[];
    companies?: CompanyOption[];
    companyPackages?: CompanyPackagePrice[];
    recentChanges: PriceChangeRow[];
};

type Tab = 'packages' | 'companies' | 'consultation';

const skeleton = <div className="h-48 animate-pulse rounded-xl bg-slate-100" />;

/** Harga & Tarif: Finance dan Super User mengubah harga; setiap perubahan wajib beralasan dan tercatat di riwayat. */
export default function Prices({ consultationFee, companyId, packages, companies, companyPackages, recentChanges }: PricesProps) {
    const [tab, setTab] = useState<Tab>(companyId ? 'companies' : 'packages');

    return (
        <CmsLayout
            title="Harga & Tarif"
            description="Ubah harga paket MCU, harga khusus perusahaan, treadmill, dan tarif konsultasi. Setiap perubahan wajib diberi alasan dan tercatat siapa yang mengubah."
            actions={
                <Link href="/cms/finance/riwayat-harga" className={buttonClass.secondary}>
                    <History size={16} />
                    Riwayat perubahan
                </Link>
            }
        >
            <div className="mb-5">
                <Segmented
                    value={tab}
                    onChange={setTab}
                    options={[
                        { value: 'packages', label: 'Paket MCU' },
                        { value: 'companies', label: 'Harga Perusahaan' },
                        { value: 'consultation', label: 'Tarif Konsultasi' },
                    ]}
                />
            </div>

            {tab === 'packages' && <PackagePrices packages={packages} />}
            {tab === 'companies' && <CompanyPrices companyId={companyId} companies={companies} rows={companyPackages} />}
            {tab === 'consultation' && <ConsultationFee fee={consultationFee} />}

            <Panel title="Perubahan terakhir" className="mt-6" actions={<Link href="/cms/finance/riwayat-harga" className="text-sm font-semibold text-primary hover:underline">Lihat semua</Link>}>
                {recentChanges.length === 0 ? (
                    <EmptyState>Belum ada perubahan harga yang tercatat.</EmptyState>
                ) : (
                    <ul className="divide-y divide-slate-100">
                        {recentChanges.map((change) => (
                            <li key={change.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-sm">
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold text-navy">{change.subject}</p>
                                    <p className="text-xs text-slate-500">
                                        {change.typeLabel} · {change.changedBy ?? '-'} ({change.changedByRole ?? '-'}) · {formatDateTime(change.changedAt)}
                                    </p>
                                </div>
                                <PriceDelta oldPrice={change.oldPrice} newPrice={change.newPrice} />
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
        </CmsLayout>
    );
}

export function PriceDelta({ oldPrice, newPrice }: { oldPrice: number | null; newPrice: number | null }) {
    const isUp = oldPrice !== null && newPrice !== null && newPrice > oldPrice;
    const isDown = oldPrice !== null && newPrice !== null && newPrice < oldPrice;

    return (
        <span className="text-sm whitespace-nowrap tabular-nums">
            <span className="text-slate-400 line-through">{oldPrice === null ? 'Belum ada' : formatCurrency(oldPrice)}</span>
            <span className="mx-1.5 text-slate-400">→</span>
            <span className={cn('font-bold', isUp ? 'text-red-600' : isDown ? 'text-emerald-600' : 'text-navy')}>{newPrice === null ? 'Dihapus' : formatCurrency(newPrice)}</span>
        </span>
    );
}

function ReasonField({ value, onChange, error }: { value: string; onChange: (value: string) => void; error?: string }) {
    return (
        <FormField id="reason" label="Alasan perubahan" error={error}>
            <input id="reason" value={value} onChange={(event) => onChange(event.target.value)} placeholder="Mis. penyesuaian tarif 2027, kontrak baru" className={inputClass(error)} />
        </FormField>
    );
}

function PackagePrices({ packages }: { packages?: PackagePrice[] }) {
    const [editing, setEditing] = useState<PackagePrice | null>(null);

    return (
        <Panel title="Harga paket MCU">
            <p className="-mt-2 mb-4 text-xs text-slate-500">Harga umum (tanpa kontrak). Isi paket/checklist pemeriksaan diatur Super User di menu Paket MCU.</p>
            {editing && <PackagePriceEditor key={editing.id} item={editing} onClose={() => setEditing(null)} />}
            {packages === undefined ? (
                skeleton
            ) : packages.length === 0 ? (
                <EmptyState>Belum ada paket MCU.</EmptyState>
            ) : (
                <DataTable
                    rows={packages}
                    rowKey={(item) => item.id}
                    columns={[
                        {
                            label: 'Paket',
                            render: (item) => (
                                <span className="flex items-start gap-2">
                                    <Package size={16} className="mt-0.5 shrink-0 text-primary" />
                                    <span>
                                        <span className="block font-semibold text-navy">{item.name}</span>
                                        <span className="font-mono text-xs text-slate-500">{item.code}</span>
                                    </span>
                                </span>
                            ),
                        },
                        { label: 'Status', render: (item) => <StatusBadge value={item.status} /> },
                        { label: 'Harga paket', className: 'text-right', render: (item) => <span className="font-bold text-navy">{formatCurrency(item.price)}</span> },
                        { label: 'Treadmill', className: 'text-right', render: (item) => (item.treadmillEnabled ? formatCurrency(item.treadmillPrice) : <span className="text-xs text-slate-400">Tidak tersedia</span>) },
                        {
                            label: '',
                            className: 'text-right',
                            render: (item) => (
                                <button type="button" onClick={() => setEditing(item)} className={cn(buttonClass.secondary, 'px-3! py-1.5! text-xs!')}>
                                    <Pencil size={14} />
                                    Ubah harga
                                </button>
                            ),
                        },
                    ]}
                />
            )}
        </Panel>
    );
}

function PackagePriceEditor({ item, onClose }: { item: PackagePrice; onClose: () => void }) {
    const form = useForm({
        price: String(item.price),
        treadmill_enabled: item.treadmillEnabled,
        treadmill_price: item.treadmillPrice !== null ? String(item.treadmillPrice) : '',
        reason: '',
    });

    return (
        <EditorCard title={`Ubah harga · ${item.code ?? ''} ${item.name ?? ''}`} onClose={onClose} processing={form.processing} onSubmit={() => form.patch(`/cms/finance/harga/paket/${item.id}`, { preserveScroll: true, onSuccess: onClose })}>
            <div className="grid gap-4 md:grid-cols-3">
                <FormField id="price" label="Harga paket" error={form.errors.price}>
                    <RupiahInput id="price" value={form.data.price} onChange={(value) => form.setData('price', value)} error={form.errors.price} />
                </FormField>
                <FormField
                    id="treadmill_price"
                    label={
                        <span className="flex items-center justify-between gap-2">
                            Harga treadmill
                            <label className="flex items-center gap-1.5 text-xs font-medium text-slate-500">
                                <input type="checkbox" checked={form.data.treadmill_enabled} onChange={(event) => form.setData('treadmill_enabled', event.target.checked)} />
                                Tersedia
                            </label>
                        </span>
                    }
                    error={form.errors.treadmill_price}
                >
                    {form.data.treadmill_enabled ? (
                        <RupiahInput id="treadmill_price" value={form.data.treadmill_price} onChange={(value) => form.setData('treadmill_price', value)} error={form.errors.treadmill_price} />
                    ) : (
                        <p className="rounded-xl border border-dashed border-line px-4 py-3 text-sm text-slate-400">Treadmill tidak ditawarkan untuk paket ini.</p>
                    )}
                </FormField>
                <ReasonField value={form.data.reason} onChange={(value) => form.setData('reason', value)} error={form.errors.reason} />
            </div>
        </EditorCard>
    );
}

function CompanyPrices({ companyId, companies, rows }: { companyId: number | null; companies?: CompanyOption[]; rows?: CompanyPackagePrice[] }) {
    const [editing, setEditing] = useState<CompanyPackagePrice | null>(null);

    const choose = (value: string) => {
        setEditing(null);
        router.get('/cms/finance/harga', value ? { company: value } : {}, { preserveState: true, preserveScroll: true, only: ['companyId', 'companyPackages'] });
    };

    return (
        <Panel title="Harga khusus perusahaan (kontrak)">
            <p className="-mt-2 mb-4 text-xs text-slate-500">Harga paket MCU yang disepakati per perusahaan. Kosongkan untuk memakai harga umum paket.</p>
            <div className="mb-4 max-w-md">
                {companies === undefined ? (
                    <div className="h-11 animate-pulse rounded-xl bg-slate-100" />
                ) : (
                    <select value={companyId ?? ''} onChange={(event) => choose(event.target.value)} className={inputClass()} aria-label="Pilih perusahaan">
                        <option value="">Pilih perusahaan…</option>
                        {companies.map((company) => (
                            <option key={company.id} value={company.id}>
                                {company.name} {company.code ? `(${company.code})` : ''}
                            </option>
                        ))}
                    </select>
                )}
            </div>

            {editing && companyId && <CompanyPriceEditor key={editing.packageId} companyId={companyId} item={editing} onClose={() => setEditing(null)} />}

            {!companyId ? (
                <EmptyState>
                    <Building2 size={20} className="mx-auto mb-2 text-slate-300" />
                    Pilih perusahaan untuk melihat harga kontraknya.
                </EmptyState>
            ) : rows === undefined ? (
                skeleton
            ) : rows.length === 0 ? (
                <EmptyState>Perusahaan ini belum punya paket MCU kontrak.</EmptyState>
            ) : (
                <DataTable
                    rows={rows}
                    rowKey={(item) => item.packageId}
                    columns={[
                        {
                            label: 'Paket',
                            render: (item) => (
                                <>
                                    <p className="font-semibold text-navy">{item.name ?? `Paket #${item.packageId}`}</p>
                                    <p className="font-mono text-xs text-slate-500">{item.code}</p>
                                </>
                            ),
                        },
                        { label: 'Status', render: (item) => <StatusBadge value={item.status} /> },
                        { label: 'Harga umum', className: 'text-right', render: (item) => <span className="text-slate-500">{formatCurrency(item.basePrice)}</span> },
                        {
                            label: 'Harga kontrak',
                            className: 'text-right',
                            render: (item) => (item.customPrice !== null ? <span className="font-bold text-navy">{formatCurrency(item.customPrice)}</span> : <span className="text-xs text-slate-400">Pakai harga umum</span>),
                        },
                        {
                            label: '',
                            className: 'text-right',
                            render: (item) => (
                                <button type="button" onClick={() => setEditing(item)} className={cn(buttonClass.secondary, 'px-3! py-1.5! text-xs!')}>
                                    <Pencil size={14} />
                                    Ubah harga
                                </button>
                            ),
                        },
                    ]}
                />
            )}
        </Panel>
    );
}

function CompanyPriceEditor({ companyId, item, onClose }: { companyId: number; item: CompanyPackagePrice; onClose: () => void }) {
    const form = useForm({ custom_price: item.customPrice !== null ? String(item.customPrice) : '', reason: '' });

    return (
        <EditorCard
            title={`Ubah harga kontrak · ${item.name ?? ''}`}
            onClose={onClose}
            processing={form.processing}
            onSubmit={() => {
                form.transform((data) => ({ ...data, custom_price: data.custom_price === '' ? null : data.custom_price }));
                form.patch(`/cms/finance/harga/perusahaan/${companyId}/paket/${item.packageId}`, { preserveScroll: true, onSuccess: onClose });
            }}
        >
            <div className="grid gap-4 md:grid-cols-2">
                <FormField id="custom_price" label={`Harga kontrak (harga umum ${formatCurrency(item.basePrice)})`} error={form.errors.custom_price}>
                    <RupiahInput id="custom_price" value={form.data.custom_price} onChange={(value) => form.setData('custom_price', value)} error={form.errors.custom_price} placeholder="Kosong = harga umum" />
                </FormField>
                <ReasonField value={form.data.reason} onChange={(value) => form.setData('reason', value)} error={form.errors.reason} />
            </div>
        </EditorCard>
    );
}

function ConsultationFee({ fee }: { fee: number }) {
    const form = useForm({ fee: String(fee), reason: '' });

    return (
        <Panel title="Tarif konsultasi">
            <div className="mb-5 flex items-center gap-4 rounded-2xl bg-primary-soft/50 p-4">
                <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white text-primary">
                    <Stethoscope size={22} />
                </span>
                <div>
                    <p className="text-xs text-slate-500">Tarif saat ini · Pelayanan Umum & Kontrol</p>
                    <p className="text-2xl font-bold text-navy">{formatCurrency(fee)}</p>
                </div>
            </div>
            <div className="grid gap-4 md:grid-cols-2">
                <FormField id="fee" label="Tarif baru" error={form.errors.fee}>
                    <RupiahInput id="fee" value={form.data.fee} onChange={(value) => form.setData('fee', value)} error={form.errors.fee} />
                </FormField>
                <ReasonField value={form.data.reason} onChange={(value) => form.setData('reason', value)} error={form.errors.reason} />
            </div>
            <p className="mt-3 text-xs text-slate-500">Berlaku untuk pendaftaran berikutnya. Kunjungan yang sudah terdaftar tetap memakai tarif lama.</p>
            <div className="mt-4 flex justify-end">
                <button type="button" disabled={form.processing} onClick={() => form.patch('/cms/finance/harga/tarif-konsultasi', { preserveScroll: true, onSuccess: () => form.setData('reason', '') })} className={buttonClass.primary}>
                    Simpan tarif
                </button>
            </div>
        </Panel>
    );
}

function EditorCard({ title, onClose, onSubmit, processing, children }: { title: string; onClose: () => void; onSubmit: () => void; processing: boolean; children: React.ReactNode }) {
    return (
        <div className="mb-5 rounded-2xl border border-primary/30 bg-primary-soft/30 p-4 sm:p-5">
            <p className="mb-4 font-bold text-navy">{title}</p>
            {children}
            <div className="mt-4 flex justify-end gap-2">
                <button type="button" onClick={onClose} className={buttonClass.secondary}>
                    Batal
                </button>
                <button type="button" disabled={processing} onClick={onSubmit} className={buttonClass.primary}>
                    Simpan harga
                </button>
            </div>
        </div>
    );
}
