import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, FileText, ImageIcon, Plus, Send, Trash2, Upload } from 'lucide-react';
import { useState, type ChangeEvent, type FormEvent } from 'react';

import { FlagBadge } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import { formatFileSize, PatientStrip, shrinkImage } from '@/components/cms/unit-ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { cn, formatDateTime } from '@/lib/utils';
import type { LabItem, StationAttachment, UnitField, UnitMeasurements, UnitSchema, UnitWorkItem } from '@/types/units';

type NurseFormProps = {
    item: UnitWorkItem;
    schema: UnitSchema;
    measurements: UnitMeasurements | [];
    qualitativeItems: string[];
    nurseNotes: string | null;
    attachments: StationAttachment[];
    reading: { label: string | null; notes: string | null; readBy: string | null; readAt: string } | null;
    canEdit: boolean;
    labFlags: Record<string, string>;
    maxFileMb: number;
};

/** Halaman kerja Nakes: unggah hasil alat & isian unit, atau form khusus Visus / Laboratorium. */
export default function NurseForm({ item, schema, measurements, qualitativeItems, nurseNotes, attachments, reading, canEdit, labFlags, maxFileMb }: NurseFormProps) {
    const isLab = schema.code === 'LAB';
    const initial: UnitMeasurements = Array.isArray(measurements) ? {} : measurements;
    const form = useForm({ measurements: initial, nurse_notes: nurseNotes ?? '' });
    const errors = form.errors as Record<string, string | undefined>;

    /** next = langsung panggil & buka pasien berikutnya di unit ini, tanpa kembali ke dasbor. */
    function save(next: boolean) {
        form.transform((data) => ({ ...data, next }));
        form.put(`/cms/unit/nakes/${item.id}`, { preserveScroll: true });
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        save(true);
    }

    const submitLabel = schema.readByDoctor ? (isLab ? 'Kirim ke dokter patologi' : 'Kirim ke dokter pembaca') : 'Simpan';
    const shortLabel = schema.readByDoctor ? 'Kirim' : 'Simpan';

    const setMeasurement = (key: string, value: string | LabItem[]) => form.setData('measurements', { ...form.data.measurements, [key]: value });

    const attachmentPanel = schema.readByDoctor && (
        <AttachmentPanel
            stationId={item.id}
            attachments={attachments}
            canEdit={canEdit}
            isRequired={schema.requiresAttachment}
            maxFileMb={maxFileMb}
            error={errors.attachments}
        />
    );

    return (
        <CmsLayout
            title={schema.label}
            description={
                schema.requiresAttachment
                    ? 'Unggah file hasil alat, isi data pendukung, lalu kirim ke dokter pembaca.'
                    : schema.readByDoctor
                      ? 'Isi hasil setiap item lab, lalu kirim ke dokter patologi untuk divalidasi.'
                      : 'Isi hasil pemeriksaan. Hasil langsung masuk ke Monitoring & Resume Poli MCU.'
            }
            actions={
                <Link href={`/cms/unit/nakes?unit=${schema.code}`} className={buttonClass.secondary}>
                    <ArrowLeft size={16} />
                    Kembali ke antrean
                </Link>
            }
        >
            <PatientStrip item={item} />

            {reading && (
                <Panel title="Bacaan dokter" className="mb-6">
                    <div className="flex flex-wrap items-center gap-3 text-sm">
                        <FlagBadge flag={item.flag} />
                        <p className="font-semibold text-navy">{reading.label}</p>
                        <p className="text-xs text-slate-500">
                            {reading.readBy} · {formatDateTime(reading.readAt)}
                        </p>
                    </div>
                    {reading.notes && <p className="mt-2 text-sm text-slate-600">{reading.notes}</p>}
                </Panel>
            )}

            {!canEdit && <p className="mb-6 rounded-xl bg-slate-100 px-4 py-3 text-sm text-slate-600">Hasil ini sudah dibaca dokter atau resume sudah diputuskan, sehingga tidak bisa diubah lagi.</p>}

            <form onSubmit={submit} className="space-y-6">
                {/* File hasil wajib (EKG, Rontgen, ...) di atas; lampiran opsional (Lab) di bawah. */}
                {schema.requiresAttachment && attachmentPanel}

                {isLab ? (
                    <LabPanel
                        items={(form.data.measurements.items as LabItem[] | undefined) ?? []}
                        qualitativeItems={qualitativeItems}
                        labFlags={labFlags}
                        canEdit={canEdit}
                        errors={errors}
                        onChange={(items) => setMeasurement('items', items)}
                    />
                ) : (
                    schema.fields.length > 0 && (
                        <Panel title={schema.code === 'MTA' ? 'Hasil pemeriksaan mata' : 'Data pendukung'}>
                            <FieldGroups fields={schema.fields} values={form.data.measurements} canEdit={canEdit} errors={errors} onChange={setMeasurement} />
                        </Panel>
                    )
                )}

                <Panel title="Catatan nakes (opsional)">
                    <textarea
                        rows={3}
                        value={form.data.nurse_notes}
                        disabled={!canEdit}
                        onChange={(event) => form.setData('nurse_notes', event.target.value)}
                        placeholder="Mis. pasien kurang kooperatif, pemeriksaan diulang 2 kali"
                        className={inputClass(errors.nurse_notes)}
                    />
                </Panel>

                {!schema.requiresAttachment && attachmentPanel}

                {canEdit && (
                    <div className="sticky bottom-2 z-10 grid grid-cols-[1fr_1.4fr] gap-2 rounded-xl border border-line bg-white/95 p-2 shadow-lg backdrop-blur sm:bottom-3 sm:flex sm:justify-end sm:rounded-2xl sm:p-3">
                        <button type="button" disabled={form.processing} onClick={() => save(false)} className={cn(buttonClass.secondary, 'px-3 text-sm sm:px-5')}>
                            <span className="sm:hidden">{shortLabel} & antrean</span>
                            <span className="hidden sm:inline">{submitLabel} & ke antrean</span>
                        </button>
                        <button type="submit" disabled={form.processing} className={cn(buttonClass.primary, 'px-3 text-sm sm:px-5')}>
                            <Send size={16} className="shrink-0" />
                            <span className="sm:hidden">{shortLabel} & berikutnya</span>
                            <span className="hidden sm:inline">{submitLabel} & panggil berikutnya</span>
                        </button>
                    </div>
                )}
            </form>
        </CmsLayout>
    );
}

function AttachmentPanel({ stationId, attachments, canEdit, isRequired, maxFileMb, error }: { stationId: number; attachments: StationAttachment[]; canEdit: boolean; isRequired: boolean; maxFileMb: number; error?: string }) {
    const [uploading, setUploading] = useState<string | null>(null);
    const [uploadError, setUploadError] = useState<string | null>(null);

    async function upload(event: ChangeEvent<HTMLInputElement>) {
        const files = Array.from(event.target.files ?? []);
        event.target.value = '';
        setUploadError(null);

        // Diunggah satu per satu agar tiap permintaan tetap di bawah batas ukuran hosting.
        for (const original of files) {
            setUploading(original.name);
            const file = await shrinkImage(original);

            if (file.size > maxFileMb * 1024 * 1024) {
                setUploadError(`${original.name} lebih dari ${maxFileMb} MB.`);
                continue;
            }

            await new Promise<void>((resolve) =>
                router.post(`/cms/unit/nakes/${stationId}/file`, { file }, {
                    forceFormData: true,
                    preserveScroll: true,
                    preserveState: true,
                    onError: (errors) => setUploadError(errors.file ?? 'File gagal diunggah.'),
                    onFinish: () => resolve(),
                }),
            );
        }

        setUploading(null);
    }

    return (
        <Panel title={isRequired ? 'File hasil (wajib)' : 'Lampiran hasil lab (opsional)'}>
            <p className="mb-3 text-xs text-slate-500">Foto (JPG/PNG) atau PDF, maksimal {maxFileMb} MB per file. Foto besar otomatis diperkecil.</p>

            {attachments.length > 0 && (
                <ul className="mb-4 divide-y divide-slate-100 rounded-xl border border-line">
                    {attachments.map((attachment) => (
                        <li key={attachment.id} className="flex items-center gap-3 px-3 py-2 text-sm">
                            {attachment.isImage ? (
                                <img src={attachment.url} alt="" className="h-12 w-12 shrink-0 rounded-lg bg-slate-100 object-cover" />
                            ) : (
                                <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-600">
                                    <FileText size={20} />
                                </span>
                            )}
                            <div className="min-w-0 flex-1">
                                <a href={attachment.url} target="_blank" rel="noreferrer" className="block truncate font-semibold text-primary hover:underline">
                                    {attachment.fileName}
                                </a>
                                <p className="text-xs text-slate-500">
                                    {formatFileSize(attachment.size)} · {attachment.uploadedBy ?? '-'}
                                </p>
                            </div>
                            {canEdit && (
                                <button
                                    type="button"
                                    onClick={() => router.delete(`/cms/unit/file/${attachment.id}`, { preserveScroll: true, preserveState: true })}
                                    className="rounded-lg p-2 text-slate-400 transition hover:bg-red-50 hover:text-red-600"
                                    aria-label={`Hapus ${attachment.fileName}`}
                                >
                                    <Trash2 size={16} />
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {canEdit && (
                <label className={cn('flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed p-6 text-center text-sm transition hover:bg-slate-50', error || uploadError ? 'border-red-300' : 'border-line')}>
                    <span className="flex items-center gap-2 font-semibold text-primary">
                        {uploading ? <ImageIcon size={18} className="animate-pulse" /> : <Upload size={18} />}
                        {uploading ? `Mengunggah ${uploading}…` : 'Pilih foto atau PDF'}
                    </span>
                    <span className="text-xs text-slate-500">Bisa memilih beberapa file sekaligus</span>
                    <input type="file" multiple accept="image/jpeg,image/png,application/pdf" onChange={upload} disabled={uploading !== null} className="sr-only" />
                </label>
            )}
            {(uploadError || error) && <p className="mt-2 text-sm text-red-600">{uploadError ?? error}</p>}
        </Panel>
    );
}

/** Kolom isian nakes, dikelompokkan (mis. telinga kanan/kiri, visus jauh/dekat). */
function FieldGroups({ fields, values, canEdit, errors, onChange }: { fields: UnitField[]; values: UnitMeasurements; canEdit: boolean; errors: Record<string, string | undefined>; onChange: (key: string, value: string) => void }) {
    const groups = fields.reduce<Record<string, UnitField[]>>((all, field) => {
        const group = field.group ?? '';
        all[group] = [...(all[group] ?? []), field];

        return all;
    }, {});

    return (
        <div className="space-y-5">
            {Object.entries(groups).map(([group, groupFields]) => (
                <div key={group}>
                    {group && <p className="mb-3 text-sm font-semibold text-navy">{group}</p>}
                    <div className={cn('grid gap-4', groupFields.length > 4 ? 'grid-cols-2 sm:grid-cols-4 lg:grid-cols-7' : 'sm:grid-cols-2')}>
                        {groupFields.map((field) => {
                            const error = errors[`measurements.${field.key}`];
                            const value = values[field.key];
                            const label = `${field.label}${field.unit && field.type === 'number' ? ` (${field.unit})` : ''}${field.required ? '' : ' · opsional'}`;

                            return (
                                <FormField key={field.key} id={field.key} label={label} error={error}>
                                    {field.type === 'select' ? (
                                        <select id={field.key} value={String(value ?? '')} disabled={!canEdit} onChange={(event) => onChange(field.key, event.target.value)} className={inputClass(error)}>
                                            <option value="">Pilih</option>
                                            {field.options?.map((option) => (
                                                <option key={option} value={option}>
                                                    {option}
                                                </option>
                                            ))}
                                        </select>
                                    ) : (
                                        <input
                                            id={field.key}
                                            type={field.type === 'number' ? 'number' : 'text'}
                                            step="any"
                                            inputMode="decimal"
                                            value={String(value ?? '')}
                                            disabled={!canEdit}
                                            onChange={(event) => onChange(field.key, event.target.value)}
                                            className={inputClass(error)}
                                        />
                                    )}
                                </FormField>
                            );
                        })}
                    </div>
                </div>
            ))}
        </div>
    );
}

const parseNumber = (value: string) => parseFloat(value.replace(',', '.'));

/** Usulan penanda item lab dari nilai rujukan ("4.0 - 10.0", "< 200", "> 40") atau hasil Negatif/Positif. */
function suggestLabFlag(value: string, reference: string | null, isQualitative: boolean): string {
    if (isQualitative) return /positif|reaktif/i.test(value) ? 'ABNORMAL' : 'NORMAL';

    const number = parseNumber(value);
    if (!reference || Number.isNaN(number)) return 'NORMAL';

    const range = reference.match(/(-?\d+(?:[.,]\d+)?)\s*[-–]\s*(-?\d+(?:[.,]\d+)?)/);
    if (range) return number < parseNumber(range[1]) ? 'LOW' : number > parseNumber(range[2]) ? 'HIGH' : 'NORMAL';

    const upper = reference.match(/^\s*<\s*=?\s*(\d+(?:[.,]\d+)?)/);
    if (upper) return number > parseNumber(upper[1]) ? 'HIGH' : 'NORMAL';

    const lower = reference.match(/^\s*>\s*=?\s*(\d+(?:[.,]\d+)?)/);
    if (lower) return number < parseNumber(lower[1]) ? 'LOW' : 'NORMAL';

    return 'NORMAL';
}

const labFlagColors: Record<string, string> = {
    NORMAL: 'text-emerald-700',
    LOW: 'text-amber-700',
    HIGH: 'text-amber-700',
    ABNORMAL: 'text-amber-700',
    CRITICAL: 'text-red-700',
};

/** Tabel item lab sesuai paket pasien. Penanda diusulkan otomatis dari nilai rujukan dan bisa diubah. */
function LabPanel({ items, qualitativeItems, labFlags, canEdit, errors, onChange }: { items: LabItem[]; qualitativeItems: string[]; labFlags: Record<string, string>; canEdit: boolean; errors: Record<string, string | undefined>; onChange: (items: LabItem[]) => void }) {
    const update = (index: number, changes: Partial<LabItem>) => onChange(items.map((row, position) => (position === index ? { ...row, ...changes } : row)));
    const isQualitative = (name: string) => qualitativeItems.includes(name);

    return (
        <Panel
            title={`Hasil laboratorium (${items.length} item)`}
            actions={
                canEdit && (
                    <button type="button" onClick={() => onChange([...items, { name: '', unit: '', reference: '', value: '', flag: 'NORMAL', manual: true }])} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                        <Plus size={14} />
                        Tambah item
                    </button>
                )
            }
        >
            {errors['measurements.items'] && <p className="mb-3 text-sm text-red-600">{errors['measurements.items']}</p>}
            {items.length === 0 ? (
                <p className="rounded-xl border border-dashed border-line p-6 text-center text-sm text-slate-500">Paket pasien tidak memuat item lab. Tambahkan item secara manual.</p>
            ) : (
                <div className="text-sm">
                    {/* Tabel di layar lebar, kartu per item di HP. */}
                    <div className={cn('hidden gap-3 border-b border-line pb-2 text-xs font-semibold text-slate-500 md:grid', canEdit ? 'md:grid-cols-[1.6fr_1.2fr_0.8fr_1.2fr_1.2fr_2.5rem]' : 'md:grid-cols-[1.6fr_1.2fr_0.8fr_1.2fr_1.2fr]')}>
                        <span>Pemeriksaan</span>
                        <span>Hasil</span>
                        <span>Satuan</span>
                        <span>Nilai rujukan</span>
                        <span>Penanda</span>
                    </div>
                    <div className="space-y-2 md:space-y-0 md:divide-y md:divide-slate-100">
                        {items.map((row, index) => {
                            const qualitative = isQualitative(row.name);
                            const valueError = errors[`measurements.items.${index}.value`];
                            const nameError = errors[`measurements.items.${index}.name`];
                            const isManual = row.manual && canEdit;

                            return (
                                <div
                                    key={index}
                                    className={cn(
                                        'grid grid-cols-2 items-center gap-x-3 gap-y-2 rounded-lg border border-line p-2.5 md:rounded-none md:border-0 md:px-0 md:py-2',
                                        canEdit ? 'md:grid-cols-[1.6fr_1.2fr_0.8fr_1.2fr_1.2fr_2.5rem]' : 'md:grid-cols-[1.6fr_1.2fr_0.8fr_1.2fr_1.2fr]',
                                    )}
                                >
                                    <div className="col-span-2 flex items-start justify-between gap-2 md:col-span-1">
                                        <div className="min-w-0 flex-1">
                                            {isManual ? (
                                                <input value={row.name} onChange={(event) => update(index, { name: event.target.value })} placeholder="Nama pemeriksaan" className={inputClass(nameError, 'py-2!')} />
                                            ) : (
                                                <span className="font-semibold text-navy">{row.name}</span>
                                            )}
                                            {!isManual && (
                                                <p className="text-[11px] text-slate-500 md:hidden">
                                                    {[row.unit, row.reference ? `rujukan ${row.reference}` : null].filter(Boolean).join(' · ') || 'Tanpa satuan / rujukan'}
                                                </p>
                                            )}
                                        </div>
                                        {canEdit && (
                                            <button type="button" onClick={() => onChange(items.filter((_, position) => position !== index))} className="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 md:hidden" aria-label="Hapus item">
                                                <Trash2 size={16} />
                                            </button>
                                        )}
                                    </div>
                                    <label className="min-w-0">
                                        <span className="mb-1 block text-[10px] font-semibold text-slate-400 uppercase md:hidden">Hasil</span>
                                        {qualitative ? (
                                            <select
                                                value={row.value}
                                                disabled={!canEdit}
                                                onChange={(event) => update(index, { value: event.target.value, flag: suggestLabFlag(event.target.value, row.reference, true) })}
                                                className={inputClass(valueError, 'py-2!')}
                                            >
                                                <option value="">Pilih</option>
                                                <option value="Negatif">Negatif</option>
                                                <option value="Positif">Positif</option>
                                            </select>
                                        ) : (
                                            <input
                                                value={row.value}
                                                disabled={!canEdit}
                                                inputMode="decimal"
                                                onChange={(event) => update(index, { value: event.target.value, flag: suggestLabFlag(event.target.value, row.reference, false) })}
                                                className={inputClass(valueError, 'py-2!')}
                                            />
                                        )}
                                    </label>
                                    <div className={cn('min-w-0 text-xs text-slate-500', isManual ? 'block' : 'hidden md:block')}>
                                        <span className="mb-1 block text-[10px] font-semibold text-slate-400 uppercase md:hidden">Satuan</span>
                                        {isManual ? <input value={row.unit ?? ''} onChange={(event) => update(index, { unit: event.target.value })} className={inputClass(undefined, 'py-2!')} /> : (row.unit ?? '-')}
                                    </div>
                                    <div className={cn('min-w-0 text-xs text-slate-500', isManual ? 'block' : 'hidden md:block')}>
                                        <span className="mb-1 block text-[10px] font-semibold text-slate-400 uppercase md:hidden">Nilai rujukan</span>
                                        {isManual ? <input value={row.reference ?? ''} onChange={(event) => update(index, { reference: event.target.value })} className={inputClass(undefined, 'py-2!')} /> : (row.reference ?? '-')}
                                    </div>
                                    <label className="min-w-0">
                                        <span className="mb-1 block text-[10px] font-semibold text-slate-400 uppercase md:hidden">Penanda</span>
                                        <select value={row.flag} disabled={!canEdit} onChange={(event) => update(index, { flag: event.target.value })} className={inputClass(undefined, cn('py-2! font-semibold', labFlagColors[row.flag]))}>
                                            {Object.entries(labFlags).map(([value, label]) => (
                                                <option key={value} value={value}>
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    {canEdit && (
                                        <button type="button" onClick={() => onChange(items.filter((_, position) => position !== index))} className="hidden rounded-lg p-2 text-slate-400 hover:bg-red-50 hover:text-red-600 md:block" aria-label="Hapus item">
                                            <Trash2 size={16} />
                                        </button>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </div>
            )}
        </Panel>
    );
}
