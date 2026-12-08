import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import CodeField, { isCodeUsed } from '@/components/cms/code-field';
import ExaminationChecklist from '@/components/cms/examination-checklist';
import { Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import RupiahInput from '@/components/form/rupiah-input';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { cn } from '@/lib/utils';
import type { ExaminationTreeUnit, McuPackage } from '@/types/api';
import type { PackageAddons } from '@/types/clinic';

type McuPackageFormProps = {
    package: McuPackage | null;
    tree: ExaminationTreeUnit[];
    /** Treadmill (tambahan berbayar) & Visus (bagian checklist paket), disimpan lokal per paket. */
    addons: PackageAddons;
    /** Perusahaan mitra (id → nama) untuk paket khusus perusahaan. */
    companies: Record<string, string>;
    /** Kode otomatis untuk paket baru (melanjutkan pola kode yang ada). */
    suggestedCode: string | null;
    /** Kode yang sudah dipakai paket lain, untuk cek langsung saat mengetik. */
    usedCodes: string[];
};

/** Item yang tercentang pada pohon checklist (dari `?packageId=`). */
function checkedIds(tree: ExaminationTreeUnit[]): number[] {
    return tree.flatMap((unit) => unit.categories.flatMap((category) => category.items.filter((item) => item.checked).map((item) => item.id)));
}

/**
 * Buat paket (POST, data + checklist sekaligus) atau ubah paket:
 * - data & harga → PATCH /mcu-packages/{id}
 * - checklist    → PUT   /mcu-packages/{id}/examinations
 */
export default function McuPackageForm({ package: mcuPackage, tree, addons, companies, suggestedCode, usedCodes }: McuPackageFormProps) {
    const isEdit = mcuPackage !== null;

    const details = useForm({
        code: mcuPackage?.code ?? suggestedCode ?? '',
        name: mcuPackage?.name ?? '',
        description: mcuPackage?.description ?? '',
        price: String(mcuPackage?.price ?? ''),
        status: mcuPackage?.status ?? 'DRAFT',
        effectiveFrom: '',
        changeReason: '',
        examinationIds: isEdit ? [] : checkedIds(tree),
        treadmillEnabled: addons.treadmillEnabled,
        treadmillPrice: addons.treadmillPrice !== null ? String(addons.treadmillPrice) : '',
        visusEnabled: addons.visusEnabled,
        isGeneral: addons.isGeneral,
        ownerCompanyId: addons.ownerCompanyId !== null ? String(addons.ownerCompanyId) : '',
    });

    const hasUsedCode = isCodeUsed(details.data.code, usedCodes);

    // Saat ubah paket, Visus ikut disimpan bersama checklist (bukan bersama data paket).
    const checklist = useForm({
        examinationIds: checkedIds(tree),
        visusEnabled: addons.visusEnabled,
        changeReason: '',
    });

    function submitDetails(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (isEdit) {
            details.transform(({ examinationIds: _ignored, effectiveFrom: _unused, visusEnabled: _checklist, ...data }) => data);
            details.patch(`/cms/mcu-packages/${mcuPackage.id}`, { preserveScroll: true });
        } else {
            details.post('/cms/mcu-packages');
        }
    }

    function submitChecklist(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        checklist.put(`/cms/mcu-packages/${mcuPackage!.id}/examinations`, { preserveScroll: true });
    }

    const treadmillAddon = () => {
        const isEnabled = details.data.treadmillEnabled;

        return (
            <div className={cn('rounded-xl border p-4 transition', isEnabled ? 'border-primary bg-primary-soft' : 'border-line')}>
                <label className="flex cursor-pointer items-start gap-3">
                    <input
                        type="checkbox"
                        checked={isEnabled}
                        onChange={(event) => details.setData('treadmillEnabled', event.target.checked)}
                        className="mt-0.5 h-4 w-4 accent-primary"
                    />
                    <span className="text-sm">
                        <span className="block font-semibold text-navy">Treadmill</span>
                        <span className="block text-xs text-slate-500">Uji latih jantung; disarankan otomatis untuk umur 30 tahun ke atas.</span>
                    </span>
                </label>
                {isEnabled && (
                    <div className="mt-3">
                        <FormField id="treadmillPrice" label="Harga tambahan" error={details.errors.treadmillPrice}>
                            <RupiahInput
                                id="treadmillPrice"
                                value={details.data.treadmillPrice}
                                onChange={(value) => details.setData('treadmillPrice', value)}
                                error={details.errors.treadmillPrice}
                            />
                        </FormField>
                    </div>
                )}
            </div>
        );
    };

    const field = (name: 'name' | 'effectiveFrom' | 'changeReason', label: string, type = 'text') => (
        <FormField id={name} label={label} error={details.errors[name]}>
            <input
                id={name}
                type={type}
                value={details.data[name]}
                onChange={(event) => details.setData(name, event.target.value)}
                className={inputClass(details.errors[name])}
            />
        </FormField>
    );

    return (
        <CmsLayout
            title={isEdit ? `Ubah ${mcuPackage.name}` : 'Buat Paket MCU'}
            description={isEdit ? 'Perubahan harga otomatis menaikkan versi paket dan tercatat di histori harga.' : undefined}
        >
            <div className="space-y-6">
                <form onSubmit={submitDetails}>
                    <Panel title="Data Paket" className="space-y-5">
                        <div className="grid gap-5 sm:grid-cols-2">
                            <CodeField
                                label="Kode Paket"
                                value={details.data.code}
                                onChange={(value) => details.setData('code', value)}
                                error={details.errors.code}
                                suggestedCode={suggestedCode}
                                usedCodes={usedCodes}
                            />
                            {field('name', 'Nama Paket')}
                            <FormField id="price" label="Harga Paket" error={details.errors.price}>
                                <RupiahInput id="price" value={details.data.price} onChange={(value) => details.setData('price', value)} error={details.errors.price} />
                            </FormField>

                            <FormField id="status" label="Status" error={details.errors.status}>
                                <select
                                    id="status"
                                    value={details.data.status}
                                    onChange={(event) => details.setData('status', event.target.value as typeof details.data.status)}
                                    className={inputClass(details.errors.status)}
                                >
                                    <option value="DRAFT">Draf</option>
                                    <option value="ACTIVE">Aktif</option>
                                    <option value="INACTIVE">Nonaktif</option>
                                </select>
                            </FormField>

                            {!isEdit && field('effectiveFrom', 'Berlaku Mulai (opsional)', 'datetime-local')}
                            {field('changeReason', 'Alasan Perubahan (opsional)')}
                        </div>

                        <FormField id="description" label="Deskripsi (opsional)" error={details.errors.description}>
                            <textarea
                                id="description"
                                rows={3}
                                value={details.data.description}
                                onChange={(event) => details.setData('description', event.target.value)}
                                className={inputClass(details.errors.description)}
                            />
                        </FormField>

                        <div className="border-t border-line pt-5">
                            <p className="text-sm font-semibold text-navy">Pemeriksaan Tambahan</p>
                            <p className="mb-3 text-xs text-slate-500">Dicentang = Front Office bisa menambahkannya saat pendaftaran dengan harga di bawah ini.</p>
                            <div className="grid gap-4 sm:grid-cols-2">{treadmillAddon()}</div>
                        </div>

                        <div className="border-t border-line pt-5">
                            <p className="text-sm font-semibold text-navy">Kepemilikan Paket</p>
                            <p className="mb-3 text-xs text-slate-500">
                                Paket khusus perusahaan otomatis masuk kontrak perusahaan tersebut dan tidak tampil untuk perusahaan lain maupun pasien perorangan.
                            </p>
                            <div className="sm:max-w-[calc(50%-0.5rem)]">
                            <FormField id="ownerCompanyId" label="Paket untuk" error={details.errors.ownerCompanyId}>
                                <select
                                    id="ownerCompanyId"
                                    value={details.data.ownerCompanyId}
                                    onChange={(event) => {
                                        details.setData((data) => ({ ...data, ownerCompanyId: event.target.value, isGeneral: event.target.value ? false : data.isGeneral }));
                                    }}
                                    className={inputClass(details.errors.ownerCompanyId)}
                                >
                                    <option value="">Umum (bisa dipakai semua perusahaan)</option>
                                    {addons.ownerCompanyId !== null && !companies[String(addons.ownerCompanyId)] && (
                                        <option value={String(addons.ownerCompanyId)}>{addons.ownerCompanyName ?? `Perusahaan #${addons.ownerCompanyId}`}</option>
                                    )}
                                    {Object.entries(companies).map(([id, name]) => (
                                        <option key={id} value={id}>
                                            Khusus {name}
                                        </option>
                                    ))}
                                </select>
                            </FormField>
                            </div>
                        </div>

                        {!details.data.ownerCompanyId && (
                        <div className="border-t border-line pt-5">
                            <p className="text-sm font-semibold text-navy">Pasien Tanpa Kontrak</p>
                            <label
                                className={cn(
                                    'mt-3 flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition sm:max-w-[calc(50%-0.5rem)]',
                                    details.data.isGeneral ? 'border-primary bg-primary-soft' : 'border-line',
                                )}
                            >
                                <input
                                    type="checkbox"
                                    checked={details.data.isGeneral}
                                    onChange={(event) => details.setData('isGeneral', event.target.checked)}
                                    className="mt-0.5 h-4 w-4 accent-primary"
                                />
                                <span className="text-sm">
                                    <span className="block font-semibold text-navy">Paket umum / perorangan</span>
                                    <span className="block text-xs text-slate-500">
                                        Ditawarkan ke pasien yang perusahaannya tidak punya kontrak paket MCU. Paket khusus perusahaan jangan dicentang.
                                    </span>
                                </span>
                            </label>
                        </div>
                        )}

                        {!isEdit && (
                            <div className="border-t border-line pt-5">
                                <p className="mb-3 text-sm font-semibold text-navy">Checklist Item Pemeriksaan</p>
                                <ExaminationChecklist
                                    tree={tree}
                                    selectedIds={details.data.examinationIds}
                                    onChange={(ids) => details.setData('examinationIds', ids)}
                                    visus={{ checked: details.data.visusEnabled, onChange: (checked) => details.setData('visusEnabled', checked) }}
                                />
                                {details.errors.examinationIds && <p className="mt-2 text-xs text-red-600">{details.errors.examinationIds}</p>}
                            </div>
                        )}

                        <div className="flex gap-3 border-t border-line pt-5">
                            <button type="submit" disabled={details.processing || hasUsedCode} className={buttonClass.primary}>
                                {details.processing ? 'Menyimpan...' : isEdit ? 'Simpan Data Paket' : 'Buat Paket'}
                            </button>
                            <Link href={isEdit ? `/cms/mcu-packages/${mcuPackage.id}` : '/cms/mcu-packages'} className={buttonClass.secondary}>
                                Batal
                            </Link>
                        </div>
                    </Panel>
                </form>

                {isEdit && (
                    <form onSubmit={submitChecklist}>
                        <Panel title="Checklist Item Pemeriksaan" className="space-y-5">
                            <ExaminationChecklist
                                tree={tree}
                                selectedIds={checklist.data.examinationIds}
                                onChange={(ids) => checklist.setData('examinationIds', ids)}
                                visus={{ checked: checklist.data.visusEnabled, onChange: (checked) => checklist.setData('visusEnabled', checked) }}
                            />

                            <FormField id="checklistReason" label="Alasan Perubahan (opsional)" error={checklist.errors.changeReason}>
                                <input
                                    id="checklistReason"
                                    value={checklist.data.changeReason}
                                    onChange={(event) => checklist.setData('changeReason', event.target.value)}
                                    className={inputClass(checklist.errors.changeReason)}
                                />
                            </FormField>

                            <button type="submit" disabled={checklist.processing || !checklist.isDirty} className={buttonClass.primary}>
                                {checklist.processing ? 'Menyimpan...' : 'Simpan Checklist'}
                            </button>
                        </Panel>
                    </form>
                )}
            </div>
        </CmsLayout>
    );
}
