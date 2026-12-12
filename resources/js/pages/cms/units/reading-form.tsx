import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, PencilLine, Save } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import { Segmented } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import { IdentityGate } from '@/components/cms/identity-gate';
import { AttachmentViewer, PatientStrip, RevisionHistory, unitIdentity } from '@/components/cms/unit-ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { flagLabels } from '@/lib/clinic';
import { cn, formatDateTime } from '@/lib/utils';
import type { ResultFlag } from '@/types/clinic';
import type { StationAttachment, StationRevisionRow, UnitMeasurements, UnitSchema, UnitWorkItem } from '@/types/units';

type ReadingFormProps = {
    photo?: string | null;
    item: UnitWorkItem;
    schema: UnitSchema;
    measurements: UnitMeasurements | [];
    measurementSummary: string;
    nurseNotes: string | null;
    attachments: StationAttachment[];
    reading: { reading: string | null; notes: string | null; fields?: Record<string, string>; flag: ResultFlag | null; readBy: string | null; readAt: string | null };
    canEdit: boolean;
    /** Resume sudah diputuskan: bacaan hanya bisa direvisi dengan alasan. */
    canRevise: boolean;
    revisions: StationRevisionRow[];
    nextId: number | null;
};

/** Halaman baca Dokter Pembaca: file hasil di kiri, data nakes & kesimpulan di kanan. */
export default function ReadingForm({ item, photo, schema, measurements, measurementSummary, nurseNotes, attachments, reading, canEdit: canEditDirectly, canRevise, revisions, nextId }: ReadingFormProps) {
    const [revising, setRevising] = useState(false);
    const canEdit = canEditDirectly || revising;
    const values: UnitMeasurements = Array.isArray(measurements) ? {} : measurements;

    const readingFields = schema.readingFields ?? [];
    const form = useForm({
        reading: reading.reading ?? '',
        reading_fields: Object.fromEntries(readingFields.map((field) => [field.key, reading.fields?.[field.key] ?? ''])) as Record<string, string>,
        flag: (reading.flag ?? 'NORMAL') as ResultFlag,
        reading_notes: reading.notes ?? '',
        revision_reason: '',
    });

    function choose(value: string) {
        const conclusion = schema.conclusions.find((option) => option.value === value);
        form.setData((data) => ({ ...data, reading: value, flag: conclusion?.flag ?? data.flag }));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform(({ revision_reason, reading: conclusion, reading_fields, ...data }) => ({
            ...data,
            // Unit dengan isian teks (Audiometri) mengirim isian, unit lain mengirim pilihan kesimpulan.
            ...(readingFields.length > 0 ? { reading_fields } : { reading: conclusion }),
            ...(revising ? { revision_reason } : {}),
        }));
        form.put(`/cms/unit/baca/${item.id}`, { preserveScroll: true });
    }

    const filledFields = schema.fields.filter((field) => values[field.key] !== undefined && values[field.key] !== null && values[field.key] !== '');

    return (
        <CmsLayout
            title={`Baca ${schema.label}`}
            description="Baca file hasil alat dan tulis kesimpulan. Hasil masuk ke Monitoring & Resume Poli MCU."
            actions={
                <>
                    <Link href="/cms/unit/baca" className={buttonClass.secondary}>
                        <ArrowLeft size={16} />
                        Daftar baca
                    </Link>
                    {nextId && (
                        <Link href={`/cms/unit/baca/${nextId}`} className={buttonClass.secondary}>
                            Berikutnya
                            <ArrowRight size={16} />
                        </Link>
                    )}
                </>
            }
        >
            <IdentityGate identity={unitIdentity(item, photo)} confirmKey={`unit:${item.id}`} enabled={canEditDirectly}>
                <PatientStrip item={item} />

                <div className="grid gap-4 sm:gap-6 xl:grid-cols-[1.5fr_1fr]">
                    <div className="space-y-6">
                        <Panel title="File hasil">
                            <AttachmentViewer attachments={attachments} />
                        </Panel>
                    </div>

                    <div className="space-y-6 xl:sticky xl:top-6 xl:self-start">
                        <Panel title="Data dari nakes">
                            {filledFields.length === 0 ? (
                                <p className="text-sm text-slate-500">Tidak ada isian tambahan.</p>
                            ) : (
                                <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                                    {filledFields.map((field) => (
                                        <div key={field.key}>
                                            <dt className="text-xs text-slate-500">
                                                {field.group ? `${field.group} · ` : ''}
                                                {field.label}
                                            </dt>
                                            <dd className="font-semibold text-navy">
                                                {String(values[field.key])} {field.type === 'number' ? field.unit : ''}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                            {measurementSummary && <p className="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600">{measurementSummary}</p>}
                            <p className="mt-3 text-xs text-slate-500">
                                Dikirim {item.performedBy ?? '-'} · {item.submittedAt ? formatDateTime(item.submittedAt) : '-'}
                            </p>
                        </Panel>

                        {nurseNotes && (
                            <Panel title="Catatan nakes">
                                <p className="text-sm text-slate-600">{nurseNotes}</p>
                            </Panel>
                        )}

                        <form onSubmit={submit}>
                            <Panel title="Kesimpulan dokter">
                                {reading.readAt && (
                                    <p className="mb-3 text-xs text-slate-500">
                                        Dibaca {reading.readBy} · {formatDateTime(reading.readAt)}
                                    </p>
                                )}

                                {readingFields.length > 0 && (
                                    <div className="space-y-3">
                                        {readingFields.map((field) => {
                                            const error = (form.errors as Record<string, string | undefined>)[`reading_fields.${field.key}`];

                                            return (
                                                <label key={field.key} className="block">
                                                    <span className="mb-1 block text-sm font-semibold text-navy">{field.label}</span>
                                                    <textarea
                                                        rows={2}
                                                        value={form.data.reading_fields[field.key] ?? ''}
                                                        disabled={!canEdit}
                                                        onChange={(event) => form.setData('reading_fields', { ...form.data.reading_fields, [field.key]: event.target.value })}
                                                        className={inputClass(error)}
                                                    />
                                                    {error && <span className="mt-1 block text-sm text-red-600">{error}</span>}
                                                </label>
                                            );
                                        })}
                                    </div>
                                )}

                                <div className="space-y-2">
                                    {schema.conclusions.map((option) => (
                                        <label
                                            key={option.value}
                                            className={cn(
                                                'flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2.5 text-sm transition',
                                                form.data.reading === option.value ? 'border-primary bg-primary-soft' : 'border-line hover:bg-slate-50',
                                                !canEdit && 'cursor-default',
                                            )}
                                        >
                                            <input type="radio" name="reading" value={option.value} checked={form.data.reading === option.value} disabled={!canEdit} onChange={() => choose(option.value)} className="accent-primary" />
                                            <span className="font-semibold text-navy">{option.label}</span>
                                        </label>
                                    ))}
                                </div>
                                {form.errors.reading && <p className="mt-2 text-sm text-red-600">{form.errors.reading}</p>}

                                <p className="mt-5 mb-2 text-sm font-semibold text-navy">Penanda hasil</p>
                                {canEdit ? (
                                    <Segmented
                                        value={form.data.flag}
                                        options={(['NORMAL', 'ATTENTION', 'CRITICAL'] as ResultFlag[]).map((value) => ({ value, label: flagLabels[value] }))}
                                        onChange={(value) => form.setData('flag', value)}
                                    />
                                ) : (
                                    <p className="text-sm">{flagLabels[form.data.flag]}</p>
                                )}

                                <p className="mt-5 mb-2 text-sm font-semibold text-navy">Ekspertise / catatan (opsional)</p>
                                <textarea
                                    rows={4}
                                    value={form.data.reading_notes}
                                    disabled={!canEdit}
                                    onChange={(event) => form.setData('reading_notes', event.target.value)}
                                    className={inputClass(form.errors.reading_notes)}
                                />

                                {revising && (
                                    <>
                                        <p className="mt-5 mb-2 text-sm font-semibold text-navy">Alasan revisi (wajib)</p>
                                        <textarea
                                            rows={2}
                                            value={form.data.revision_reason}
                                            onChange={(event) => form.setData('revision_reason', event.target.value)}
                                            placeholder="Mis. salah membaca irama, koreksi kesimpulan setelah konsultasi"
                                            className={inputClass(form.errors.revision_reason)}
                                        />
                                        {form.errors.revision_reason && <p className="mt-1 text-sm text-red-600">{form.errors.revision_reason}</p>}
                                        <p className="mt-1 text-xs text-slate-500">Bacaan lama tersimpan di riwayat. Poli MCU diminta meninjau ulang sertifikat.</p>
                                    </>
                                )}

                                {canEdit ? (
                                    <div className="mt-5 flex gap-2">
                                        {revising && (
                                            <button type="button" onClick={() => setRevising(false)} className={buttonClass.secondary}>
                                                Batal
                                            </button>
                                        )}
                                        <button type="submit" disabled={form.processing} className={cn(buttonClass.primary, 'flex-1')}>
                                            <Save size={16} />
                                            {revising ? 'Simpan revisi' : reading.readAt ? 'Perbarui bacaan' : nextId ? 'Simpan & baca berikutnya' : 'Simpan bacaan'}
                                        </button>
                                    </div>
                                ) : (
                                    <div className="mt-5 flex flex-wrap items-center gap-3 rounded-xl bg-slate-100 px-4 py-3 text-sm text-slate-600">
                                        <p className="mr-auto">Resume Fit to Work sudah diputuskan.{canRevise ? ' Perubahan hanya lewat revisi dengan alasan.' : ''}</p>
                                        {canRevise && (
                                            <button type="button" onClick={() => setRevising(true)} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                                                <PencilLine size={14} />
                                                Revisi bacaan
                                            </button>
                                        )}
                                    </div>
                                )}
                            </Panel>
                        </form>
                    </div>
                </div>

                <RevisionHistory revisions={revisions} />
            </IdentityGate>
        </CmsLayout>
    );
}
