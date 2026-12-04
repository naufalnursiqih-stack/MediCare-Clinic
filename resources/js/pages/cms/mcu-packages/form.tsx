import { Link, useForm } from '@inertiajs/react';
import { CheckCircle2, RefreshCw, XCircle } from 'lucide-react';
import type { FormEvent } from 'react';

import ExaminationChecklist from '@/components/cms/examination-checklist';
import { Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import type { ExaminationTreeUnit, McuPackage } from '@/types/api';

type McuPackageFormProps = {
    package: McuPackage | null;
    tree: ExaminationTreeUnit[];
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
export default function McuPackageForm({ package: mcuPackage, tree, suggestedCode, usedCodes }: McuPackageFormProps) {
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
    });

    const normalizedCode = details.data.code.trim().toUpperCase();
    const isCodeUsed = normalizedCode !== '' && usedCodes.includes(normalizedCode);

    const checklist = useForm({
        examinationIds: checkedIds(tree),
        changeReason: '',
    });

    function submitDetails(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (isEdit) {
            details.transform(({ examinationIds: _ignored, effectiveFrom: _unused, ...data }) => data);
            details.patch(`/cms/mcu-packages/${mcuPackage.id}`, { preserveScroll: true });
        } else {
            details.post('/cms/mcu-packages');
        }
    }

    function submitChecklist(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        checklist.put(`/cms/mcu-packages/${mcuPackage!.id}/examinations`, { preserveScroll: true });
    }

    const field = (name: 'name' | 'price' | 'effectiveFrom' | 'changeReason', label: string, type = 'text') => (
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
                            <FormField id="code" label="Kode Paket" error={details.errors.code}>
                                <div className="flex gap-2">
                                    <input
                                        id="code"
                                        value={details.data.code}
                                        onChange={(event) => details.setData('code', event.target.value.toUpperCase())}
                                        className={inputClass(details.errors.code || (isCodeUsed ? 'used' : undefined), 'font-mono')}
                                    />
                                    {suggestedCode && details.data.code !== suggestedCode && (
                                        <button type="button" title="Pakai kode otomatis" onClick={() => details.setData('code', suggestedCode)} className={buttonClass.secondary}>
                                            <RefreshCw size={15} />
                                        </button>
                                    )}
                                </div>
                                {normalizedCode !== '' &&
                                    (isCodeUsed ? (
                                        <p className="flex items-center gap-1 text-xs font-semibold text-red-600">
                                            <XCircle size={13} /> Kode sudah terpakai paket lain
                                        </p>
                                    ) : (
                                        <p className="flex items-center gap-1 text-xs text-emerald-700">
                                            <CheckCircle2 size={13} /> Kode tersedia{suggestedCode === details.data.code && ' · dibuat otomatis'}
                                        </p>
                                    ))}
                            </FormField>
                            {field('name', 'Nama Paket')}
                            {field('price', 'Harga (Rp)', 'number')}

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

                        {!isEdit && (
                            <div className="border-t border-line pt-5">
                                <p className="mb-3 text-sm font-semibold text-navy">Checklist Item Pemeriksaan</p>
                                <ExaminationChecklist
                                    tree={tree}
                                    selectedIds={details.data.examinationIds}
                                    onChange={(ids) => details.setData('examinationIds', ids)}
                                />
                                {details.errors.examinationIds && <p className="mt-2 text-xs text-red-600">{details.errors.examinationIds}</p>}
                            </div>
                        )}

                        <div className="flex gap-3 border-t border-line pt-5">
                            <button type="submit" disabled={details.processing || isCodeUsed} className={buttonClass.primary}>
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
