import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, BellRing, Ban, FileText, ImageIcon, PencilLine, Play, Plus, Send, SkipForward, Trash2, Upload } from 'lucide-react';
import { useState, type ChangeEvent, type FormEvent } from 'react';

import { FlagBadge } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import { IdentityGate } from '@/components/cms/identity-gate';
import { formatFileSize, PatientStrip, RevisionHistory, shrinkImage, unitIdentity } from '@/components/cms/unit-ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { durationSince } from '@/lib/clinic';
import { cn, formatDateTime } from '@/lib/utils';
import type { LabItem, StationAttachment, StationRevisionRow, UnitField, UnitMeasurements, UnitSchema, UnitWorkItem } from '@/types/units';

type NurseFormProps = {
    photo?: string | null;
    item: UnitWorkItem;
    schema: UnitSchema;
    measurements: UnitMeasurements | [];
    qualitativeItems: string[];
    nurseNotes: string | null;
    attachments: StationAttachment[];
    reading: { label: string | null; notes: string | null; readBy: string | null; readAt: string } | null;
    canEdit: boolean;
    /** Hasil sudah terkunci tetapi bisa direvisi dengan alasan (pemeriksaan unit ini sendiri). */
    canRevise: boolean;
    revisions: StationRevisionRow[];
    labFlags: Record<string, string>;
    maxFileMb: number;
    /** Peringatan tekanan darah (treadmill). */
    alert: string | null;
    reserveMinutes: number;
};

/** Halaman kerja Nakes: unggah hasil alat & isian unit, atau form khusus Visus / Laboratorium. */
export default function NurseForm({ item, photo, schema, measurements, qualitativeItems, nurseNotes, attachments, reading, canEdit: canEditDirectly, canRevise, revisions, labFlags, maxFileMb, alert, reserveMinutes }: NurseFormProps) {
    const [revising, setRevising] = useState(false);
    const canEdit = canEditDirectly || revising;
    const isLab = schema.code === 'LAB';
    const initial: UnitMeasurements = Array.isArray(measurements) ? {} : measurements;
    const form = useForm({ measurements: initial, nurse_notes: nurseNotes ?? '', revision_reason: '' });
    const errors = form.errors as Record<string, string | undefined>;

    /** next = langsung panggil & buka pasien berikutnya di unit ini, tanpa kembali ke dasbor. */
    function save(next: boolean) {
        form.transform(({ revision_reason, ...data }) => (revising ? { ...data, revision_reason } : { ...data, next }));
        form.put(`/cms/unit/nakes/${item.id}`, { preserveScroll: true });
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        save(true);
    }

    const submitLabel = schema.readByDoctor ? 'Kirim ke dokter pembaca' : 'Simpan';
    const shortLabel = schema.readByDoctor ? 'Kirim' : 'Simpan';

    const setMeasurement = (key: string, value: string | LabItem[]) => form.setData('measurements', { ...form.data.measurements, [key]: value });

    const attachmentPanel = schema.readByDoctor && (
        <AttachmentPanel
            stationId={item.id}
            attachments={attachments}
            canEdit={canEditDirectly}
            canUpload={canEdit}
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
                    : 'Isi hasil pemeriksaan. Hasil langsung masuk ke Monitoring & Resume Poli MCU.'
            }
            actions={
                <Link href={`/cms/unit/nakes?unit=${schema.code}`} className={buttonClass.secondary}>
                    <ArrowLeft size={16} />
                    Kembali ke antrean
                </Link>
            }
        >
            <IdentityGate identity={unitIdentity(item, photo)} confirmKey={`unit:${item.id}`} enabled={canEditDirectly}>
                <PatientStrip item={item} />

                {alert && (
                    <p className="mb-6 flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">
                        <AlertTriangle size={18} className="mt-0.5 shrink-0" />
                        {alert}
                    </p>
                )}

                {item.status === 'CALLED' && (
                    <div className="mb-6 flex flex-wrap items-center gap-3 rounded-2xl border border-violet-200 bg-violet-50 px-4 py-3 text-sm">
                        <BellRing size={18} className="text-violet-700" />
                        <p className="mr-auto text-violet-800">
                            Pasien sudah dipanggil{item.calledAt ? ` ${durationSince(item.calledAt)} lalu` : ''}. Tekan <b>Mulai</b> saat pasien tiba. Panggilan dicadangkan {reserveMinutes} menit.
                        </p>
                        <button type="button" onClick={() => router.post(`/cms/unit/nakes/${item.id}/lewati`)} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                            <SkipForward size={14} />
                            Tidak hadir
                        </button>
                        <button type="button" onClick={() => router.post(`/cms/unit/nakes/${item.id}/mulai`)} className={cn(buttonClass.primary, 'px-3 py-2')}>
                            <Play size={14} />
                            Mulai
                        </button>
                    </div>
                )}

                {item.status === 'NOT_PERFORMED' && (
                    <p className="mb-6 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">
                        Pemeriksaan tidak dilakukan: {item.notPerformedReason}
                        {item.followUpPlan && ` · Rencana: ${followUpLabels[item.followUpPlan]}`}
                    </p>
                )}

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

                {!canEdit && item.status !== 'NOT_PERFORMED' && (
                    <div className="mb-6 flex flex-wrap items-center gap-3 rounded-xl bg-slate-100 px-4 py-3 text-sm text-slate-600">
                        <p className="mr-auto">Hasil ini sudah dibaca dokter atau resume sudah diputuskan.{canRevise ? ' Perubahan hanya lewat revisi dengan alasan.' : ''}</p>
                        {canRevise && (
                            <button type="button" onClick={() => setRevising(true)} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                                <PencilLine size={14} />
                                Revisi hasil
                            </button>
                        )}
                    </div>
                )}

                {revising && (
                    <Panel title="Revisi hasil" className="mb-6 border-amber-200">
                        <FormField id="revision_reason" label="Alasan revisi (wajib)" error={errors.revision_reason}>
                            <textarea
                                id="revision_reason"
                                rows={2}
                                value={form.data.revision_reason}
                                onChange={(event) => form.setData('revision_reason', event.target.value)}
                                placeholder="Mis. salah input nilai Hb, file hasil tertukar dengan pasien lain"
                                className={inputClass(errors.revision_reason)}
                            />
                        </FormField>
                        <p className="mt-2 text-xs text-slate-500">
                            Isi lama tetap tersimpan di riwayat. {schema.readByDoctor ? 'Hasil dikirim ulang ke dokter pembaca. ' : ''}Bila sertifikat sudah terbit, Poli MCU diminta meninjau ulang.
                        </p>
                    </Panel>
                )}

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

                    {canEdit && (item.status === 'WAITING' || item.status === 'CALLED' || item.status === 'IN_PROGRESS' || item.status === 'SAMPLE_TAKEN') && <NotPerformedPanel stationId={item.id} />}

                    {revising && (
                        <div className="sticky bottom-2 z-10 flex justify-end gap-2 rounded-xl border border-line bg-white/95 p-2 shadow-lg backdrop-blur sm:bottom-3 sm:rounded-2xl sm:p-3">
                            <button type="button" onClick={() => setRevising(false)} className={cn(buttonClass.secondary, 'px-3 text-sm sm:px-5')}>
                                Batal
                            </button>
                            <button type="submit" disabled={form.processing} className={cn(buttonClass.primary, 'px-3 text-sm sm:px-5')}>
                                <Send size={16} className="shrink-0" />
                                Simpan revisi
                            </button>
                        </div>
                    )}

                    {canEditDirectly && (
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

                <RevisionHistory revisions={revisions} />
            </IdentityGate>
        </CmsLayout>
    );
}

const followUpLabels: Record<'SUSULAN' | 'RUJUKAN' | 'TIDAK_ADA', string> = {
    SUSULAN: 'Pemeriksaan susulan',
    RUJUKAN: 'Rujukan ke luar',
    TIDAK_ADA: 'Tidak ada tindak lanjut',
};

/** Pemeriksaan ada di paket tetapi tidak bisa dikerjakan (alat rusak, kondisi pasien, dll.). */
function NotPerformedPanel({ stationId }: { stationId: number }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ reason: string; plan: 'SUSULAN' | 'RUJUKAN' | 'TIDAK_ADA' }>({ reason: '', plan: 'SUSULAN' });

    if (!open) {
        return (
            <button type="button" onClick={() => setOpen(true)} className="inline-flex items-center gap-2 text-sm font-semibold text-red-600 hover:underline">
                <Ban size={14} />
                Pemeriksaan tidak bisa dilakukan?
            </button>
        );
    }

    return (
        <Panel title="Tandai tidak dilakukan">
            <div className="space-y-3">
                <FormField id="not_performed_reason" label="Alasan" error={form.errors.reason}>
                    <input
                        id="not_performed_reason"
                        value={form.data.reason}
                        onChange={(event) => form.setData('reason', event.target.value)}
                        placeholder="Mis. alat rusak, pasien sedang haid, tekanan darah terlalu tinggi"
                        className={inputClass(form.errors.reason)}
                    />
                </FormField>
                <FormField id="not_performed_plan" label="Rencana tindak lanjut" error={form.errors.plan}>
                    <select id="not_performed_plan" value={form.data.plan} onChange={(event) => form.setData('plan', event.target.value as typeof form.data.plan)} className={inputClass(form.errors.plan)}>
                        {Object.entries(followUpLabels).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </FormField>
                <p className="text-xs text-slate-500">Bila susulan atau rujukan, resume pasien tetap berstatus draf sampai hasilnya diserahkan ke Front Office.</p>
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={() => setOpen(false)} className={buttonClass.secondary}>
                        Batal
                    </button>
                    <button type="button" disabled={form.processing} onClick={() => form.post(`/cms/unit/nakes/${stationId}/tidak-dilakukan`)} className={cn(buttonClass.primary, 'bg-red-600 hover:bg-red-700')}>
                        Simpan
                    </button>
                </div>
            </div>
        </Panel>
    );
}

function AttachmentPanel({ stationId, attachments, canEdit, canUpload, isRequired, maxFileMb, error }: { stationId: number; attachments: StationAttachment[]; canEdit: boolean; canUpload: boolean; isRequired: boolean; maxFileMb: number; error?: string }) {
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

            {canUpload && (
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
    const visibleFields = fields.filter((field) => !field.showWhen || values[field.showWhen[0]] === field.showWhen[1]);
    const groups = visibleFields.reduce<Record<string, UnitField[]>>((all, field) => {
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

                            if (field.type === 'choice') {
                                return (
                                    <div key={field.key} className="col-span-full">
                                        <p className="mb-2 text-sm font-semibold text-navy">{label}</p>
                                        <div className="flex flex-wrap gap-2">
                                            {field.options?.map((option) => (
                                                <button
                                                    key={option}
                                                    type="button"
                                                    disabled={!canEdit}
                                                    onClick={() => onChange(field.key, value === option && !field.required ? '' : option)}
                                                    className={cn(
                                                        'min-w-16 rounded-xl border px-4 py-3 text-base font-semibold transition disabled:opacity-60',
                                                        value === option ? 'border-primary bg-primary text-white' : 'border-line bg-white text-navy hover:border-primary',
                                                    )}
                                                >
                                                    {option}
                                                </button>
                                            ))}
                                        </div>
                                        {error && <p className="mt-1 text-sm text-red-600">{error}</p>}
                                    </div>
                                );
                            }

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

/** Urutan kelompok seperti formulir lama; kelompok lain menyusul sesuai urutan item. */
const labCategoryOrder = ['Hematologi', 'Kimia', 'Golongan Darah', 'Imunoserologi', 'Urine', 'NAPZA'];

/**
 * Item lab sesuai paket pasien, dikelompokkan (Hematologi, Kimia, ...) dan dipadatkan dua kolom
 * agar puluhan item muat tanpa banyak menggulir. Penanda diusulkan otomatis dari nilai rujukan dan bisa diubah.
 */
function LabPanel({ items, qualitativeItems, labFlags, canEdit, errors, onChange }: { items: LabItem[]; qualitativeItems: string[]; labFlags: Record<string, string>; canEdit: boolean; errors: Record<string, string | undefined>; onChange: (items: LabItem[]) => void }) {
    const update = (index: number, changes: Partial<LabItem>) => onChange(items.map((row, position) => (position === index ? { ...row, ...changes } : row)));
    const remove = (index: number) => onChange(items.filter((_, position) => position !== index));
    const isQualitative = (name: string) => qualitativeItems.includes(name);
    const filled = items.filter((row) => row.value.trim() !== '').length;

    // Kelompokkan sambil menyimpan indeks asli (untuk update & pesan error).
    const groups = new Map<string, { row: LabItem; index: number }[]>();
    items.forEach((row, index) => {
        const category = row.manual ? 'Tambahan' : row.category || 'Lainnya';
        groups.set(category, [...(groups.get(category) ?? []), { row, index }]);
    });
    const ordered = [...groups.entries()].sort(([a], [b]) => {
        const rank = (name: string) => (labCategoryOrder.includes(name) ? labCategoryOrder.indexOf(name) : name === 'Tambahan' ? 99 : 50);

        return rank(a) - rank(b);
    });

    return (
        <Panel
            title={`Hasil laboratorium (${filled}/${items.length} terisi)`}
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
                <div className="space-y-4">
                    {ordered.map(([category, rows]) => (
                        <section key={category}>
                            <h3 className="mb-1.5 rounded-md bg-sky-50 px-2.5 py-1 text-xs font-bold tracking-wide text-navy uppercase">
                                {category} <span className="font-medium text-slate-400 normal-case">· {rows.length} item</span>
                            </h3>
                            <div className="grid gap-x-6 xl:grid-cols-2">
                                {rows.map(({ row, index }) => (
                                    <LabRow
                                        key={index}
                                        row={row}
                                        qualitative={isQualitative(row.name)}
                                        labFlags={labFlags}
                                        canEdit={canEdit}
                                        valueError={errors[`measurements.items.${index}.value`]}
                                        nameError={errors[`measurements.items.${index}.name`]}
                                        onChange={(changes) => update(index, changes)}
                                        onRemove={() => remove(index)}
                                    />
                                ))}
                            </div>
                        </section>
                    ))}
                </div>
            )}
        </Panel>
    );
}

/** Satu baris item lab yang ringkas: nama, hasil (sempit), rujukan & satuan, penanda, hapus. */
function LabRow({ row, qualitative, labFlags, canEdit, valueError, nameError, onChange, onRemove }: { row: LabItem; qualitative: boolean; labFlags: Record<string, string>; canEdit: boolean; valueError?: string; nameError?: string; onChange: (changes: Partial<LabItem>) => void; onRemove: () => void }) {
    const isManual = row.manual && canEdit;
    const compact = 'h-8 rounded-md border px-2 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 disabled:bg-slate-50';

    return (
        <div className="flex items-center gap-2 border-b border-slate-100 py-0.5">
            <div className="min-w-0 flex-1">
                {isManual ? (
                    <div className="flex gap-1">
                        <input value={row.name} onChange={(event) => onChange({ name: event.target.value })} placeholder="Nama pemeriksaan" className={cn(compact, 'w-full', nameError ? 'border-red-300' : 'border-line')} />
                        <input value={row.unit ?? ''} onChange={(event) => onChange({ unit: event.target.value })} placeholder="Satuan" className={cn(compact, 'w-20 border-line')} />
                        <input value={row.reference ?? ''} onChange={(event) => onChange({ reference: event.target.value })} placeholder="Rujukan" className={cn(compact, 'w-24 border-line')} />
                    </div>
                ) : (
                    <p className="truncate text-sm font-semibold text-navy" title={row.name}>
                        {row.name}
                    </p>
                )}
            </div>
            {qualitative ? (
                <select
                    value={row.value}
                    disabled={!canEdit}
                    onChange={(event) => onChange({ value: event.target.value, flag: suggestLabFlag(event.target.value, row.reference, true) })}
                    aria-label={`Hasil ${row.name}`}
                    className={cn(compact, 'w-24 shrink-0 bg-white', valueError ? 'border-red-300 bg-red-50' : 'border-line')}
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
                    onChange={(event) => onChange({ value: event.target.value, flag: suggestLabFlag(event.target.value, row.reference, false) })}
                    aria-label={`Hasil ${row.name}`}
                    title={valueError}
                    className={cn(compact, 'w-24 shrink-0 text-right font-semibold', valueError ? 'border-red-300 bg-red-50' : 'border-line')}
                />
            )}
            {/* Nilai rujukan lalu satuan dalam satu baris, di kanan kolom hasil. */}
            {!isManual && (
                <span className="w-36 shrink-0 truncate text-xs text-slate-500" title={[row.reference, row.unit].filter(Boolean).join(' ')}>
                    {row.reference || '-'}
                    {row.unit && <span className="text-slate-400"> {row.unit}</span>}
                </span>
            )}
            <select
                value={row.flag}
                disabled={!canEdit}
                onChange={(event) => onChange({ flag: event.target.value })}
                aria-label={`Penanda ${row.name}`}
                className={cn(compact, 'w-24 shrink-0 border-line bg-white text-xs font-semibold', labFlagColors[row.flag])}
            >
                {Object.entries(labFlags).map(([value, label]) => (
                    <option key={value} value={value}>
                        {label}
                    </option>
                ))}
            </select>
            {canEdit && (
                <button type="button" onClick={onRemove} className="shrink-0 rounded-md p-1 text-slate-300 hover:bg-red-50 hover:text-red-600" aria-label={`Hapus ${row.name || 'item'}`}>
                    <Trash2 size={14} />
                </button>
            )}
        </div>
    );
}
