import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Save } from 'lucide-react';
import type { FormEvent } from 'react';

import { Segmented } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import { AttachmentViewer, PatientStrip } from '@/components/cms/unit-ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { flagLabels } from '@/lib/clinic';
import { cn, formatDateTime } from '@/lib/utils';
import type { ResultFlag } from '@/types/clinic';
import type { LabItem, StationAttachment, UnitMeasurements, UnitSchema, UnitWorkItem } from '@/types/units';

type ReadingFormProps = {
    item: UnitWorkItem;
    schema: UnitSchema;
    measurements: UnitMeasurements | [];
    measurementSummary: string;
    nurseNotes: string | null;
    labFlags: Record<string, string>;
    attachments: StationAttachment[];
    reading: { reading: string | null; notes: string | null; flag: ResultFlag | null; readBy: string | null; readAt: string | null };
    canEdit: boolean;
    nextId: number | null;
};

/** Halaman baca Dokter Pembaca: file hasil di kiri, data nakes & kesimpulan di kanan. */
export default function ReadingForm({ item, schema, measurements, measurementSummary, nurseNotes, labFlags, attachments, reading, canEdit, nextId }: ReadingFormProps) {
    const values: UnitMeasurements = Array.isArray(measurements) ? {} : measurements;
    const labItems = (values.items as LabItem[] | undefined) ?? [];
    const isLab = schema.code === 'LAB';

    const form = useForm({
        reading: reading.reading ?? '',
        // Lab: penanda awal dari nilai rujukan yang diisi nakes.
        flag: (reading.flag ?? 'NORMAL') as ResultFlag,
        reading_notes: reading.notes ?? '',
    });

    function choose(value: string) {
        const conclusion = schema.conclusions.find((option) => option.value === value);
        form.setData((data) => ({ ...data, reading: value, flag: conclusion?.flag ?? data.flag }));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put(`/cms/unit/baca/${item.id}`, { preserveScroll: true });
    }

    const filledFields = schema.fields.filter((field) => values[field.key] !== undefined && values[field.key] !== null && values[field.key] !== '');

    return (
        <CmsLayout
            title={`Baca ${schema.label}`}
            description={isLab ? 'Validasi hasil laboratorium yang diisi nakes.' : 'Baca file hasil alat dan tulis kesimpulan. Hasil masuk ke Monitoring & Resume Poli MCU.'}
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
            <PatientStrip item={item} />

            <div className="grid gap-4 sm:gap-6 xl:grid-cols-[1.5fr_1fr]">
                <div className="space-y-6">
                    {isLab && (
                        <Panel title={`Hasil laboratorium (${labItems.length} item)`}>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[560px] text-sm">
                                    <thead>
                                        <tr className="border-b border-line text-left text-xs text-slate-500">
                                            <th className="py-2 pr-3 font-semibold">Pemeriksaan</th>
                                            <th className="py-2 pr-3 font-semibold">Hasil</th>
                                            <th className="py-2 pr-3 font-semibold">Satuan</th>
                                            <th className="py-2 pr-3 font-semibold">Nilai rujukan</th>
                                            <th className="py-2 font-semibold">Penanda</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {labItems.map((row, index) => (
                                            <tr key={index} className={cn(row.flag !== 'NORMAL' && 'bg-amber-50/50')}>
                                                <td className="py-2 pr-3 font-semibold text-navy">{row.name}</td>
                                                <td className="py-2 pr-3 font-semibold">{row.value}</td>
                                                <td className="py-2 pr-3 text-xs text-slate-500">{row.unit ?? '-'}</td>
                                                <td className="py-2 pr-3 text-xs text-slate-500">{row.reference ?? '-'}</td>
                                                <td className={cn('py-2 text-xs font-semibold', row.flag === 'NORMAL' ? 'text-emerald-700' : row.flag === 'CRITICAL' ? 'text-red-700' : 'text-amber-700')}>
                                                    {labFlags[row.flag] ?? row.flag}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Panel>
                    )}

                    {(!isLab || attachments.length > 0) && (
                        <Panel title={isLab ? 'Lampiran' : 'File hasil'}>
                            <AttachmentViewer attachments={attachments} />
                        </Panel>
                    )}
                </div>

                <div className="space-y-6 xl:sticky xl:top-6 xl:self-start">
                    {!isLab && (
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
                    )}

                    {nurseNotes && (
                        <Panel title="Catatan nakes">
                            <p className="text-sm text-slate-600">{nurseNotes}</p>
                        </Panel>
                    )}

                    <form onSubmit={submit}>
                        <Panel title={isLab ? 'Validasi dokter' : 'Kesimpulan dokter'}>
                            {reading.readAt && (
                                <p className="mb-3 text-xs text-slate-500">
                                    Dibaca {reading.readBy} · {formatDateTime(reading.readAt)}
                                </p>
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

                            <p className="mt-5 mb-2 text-sm font-semibold text-navy">{isLab ? 'Catatan validasi (opsional)' : 'Ekspertise / catatan (opsional)'}</p>
                            <textarea
                                rows={4}
                                value={form.data.reading_notes}
                                disabled={!canEdit}
                                onChange={(event) => form.setData('reading_notes', event.target.value)}
                                className={inputClass(form.errors.reading_notes)}
                            />

                            {canEdit ? (
                                <button type="submit" disabled={form.processing} className={cn(buttonClass.primary, 'mt-5 w-full')}>
                                    <Save size={16} />
                                    {reading.readAt ? 'Perbarui bacaan' : nextId ? 'Simpan & baca berikutnya' : 'Simpan bacaan'}
                                </button>
                            ) : (
                                <p className="mt-5 rounded-xl bg-slate-100 px-4 py-3 text-sm text-slate-600">Resume Fit to Work sudah diputuskan, bacaan tidak bisa diubah.</p>
                            )}
                        </Panel>
                    </form>
                </div>
            </div>
        </CmsLayout>
    );
}
