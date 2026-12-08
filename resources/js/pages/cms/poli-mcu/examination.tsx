import { Link, useForm } from '@inertiajs/react';
import { CheckCircle2, LoaderCircle } from 'lucide-react';
import type { ReactNode } from 'react';

import { AnthropometrySummary } from '@/components/cms/anthropometry';
import { EmptyState, FitBadge, PillToggleList, QueueNumber, RequirementTag, Segmented, StationChips } from '@/components/cms/clinic-ui';
import { DetailList, Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { durationSince, genderLabel, workAreaLabel } from '@/lib/clinic';
import { cn } from '@/lib/utils';
import type { FitStatus, Measurements, Visit } from '@/types/clinic';

/** Item ketajaman (visus jauh) juga menyimpan nilai kanan/kiri & kacamata. */
type Answer = { value: string | null; side: string | null; note: string | null; right?: string | null; left?: string | null; glasses?: string | null };
type Answers = Record<string, Answer>;

type FormItem = { key: string; label: string; options: string[]; normal: string | null; sides: boolean; optional: boolean; acuity: boolean };
type FormSection = { key: string; title: string; group: 'anamnesis' | 'physical'; optional: boolean; note: string | null; items: FormItem[] };

type ExaminationData = {
    exposures: string[];
    ppe_usage: string;
    work_accident: string;
    complaint: string;
    anamnesis: Answers;
    physical_exam: Answers;
    odontogram: Record<string, string>;
    other_notes: string;
    control_date: string;
};

type ExaminationProps = {
    visit: Visit | null;
    photo?: string | null;
    measurements?: Measurements | null;
    measuredBy?: string | null;
    examination?: ExaminationData;
    sections?: FormSection[];
    teeth?: number[];
    lastResult?: { decision: FitStatus; label: string; date: string } | null;
    nextVisits: Visit[];
    /** Unit penunjang tempat pasien sedang diperiksa (pemeriksaan dokter belum bisa dimulai). */
    busyAt?: string | null;
    exposureOptions?: string[];
};

const SIDES = ['Kanan', 'Kiri', 'Kanan & Kiri'];

/**
 * Pemeriksaan Poli MCU dengan susunan formulir lama klinik.
 * Item wajib sudah terisi nilai normal — dokter cukup mengubah yang tidak normal.
 */
export default function Examination({ visit, photo, measurements, measuredBy, examination, sections, teeth, lastResult, nextVisits, exposureOptions, busyAt }: ExaminationProps) {
    if (!visit || !examination || !sections || !teeth || !exposureOptions) {
        return (
            <CmsLayout title="Pemeriksaan Poli MCU">
                <Panel>
                    <EmptyState>
                        Semua peserta sudah diperiksa di Poli MCU.
                        <br />
                        <Link href="/cms/poli-mcu/resume" className={cn(buttonClass.primary, 'mt-4')}>
                            Ke resume
                        </Link>
                    </EmptyState>
                </Panel>
            </CmsLayout>
        );
    }

    return (
        <CmsLayout title="Pemeriksaan Poli MCU" description="Isian wajib sudah bernilai normal — ubah hanya yang tidak normal. Isian opsional boleh dikosongkan.">
            {busyAt && (
                <p className="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    Pasien ini sedang diperiksa di <b>{busyAt}</b>. Tunggu sampai selesai di sana, atau periksa pasien lain dulu.
                </p>
            )}
            <div className="grid grid-cols-1 gap-4 sm:gap-6 xl:grid-cols-[300px_minmax(0,1fr)]">
                <aside className="space-y-6 xl:sticky xl:top-6 xl:self-start">
                    <Panel>
                        <div className="flex gap-3">
                            {photo && <img src={photo} alt={`Foto ${visit.patient.name}`} className="h-16 w-16 shrink-0 rounded-xl object-cover" />}
                            <div className="min-w-0">
                                <p className="text-lg font-bold text-navy">{visit.patient.name}</p>
                                <p className="text-xs text-slate-500">
                                    RM {visit.patient.medicalRecordNumber ?? '-'} · {visit.patient.age ?? '-'} th · {genderLabel(visit.patient.gender)}
                                </p>
                            </div>
                        </div>
                        <div className="my-3 flex flex-wrap gap-2">
                            <QueueNumber value={visit.queueNumber} />
                            <span className="rounded-full bg-primary-soft px-2.5 py-1 text-xs font-semibold text-primary">{visit.mcuTypeLabel}</span>
                            <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{workAreaLabel(visit.patient.workArea)}</span>
                        </div>
                        <DetailList
                            items={[
                                ['Perusahaan', visit.patient.companyName],
                                ['Jabatan', visit.patient.jobPosition],
                                ['Paket', visit.packageName],
                                ['MCU terakhir', lastResult ? <FitBadge key="fit" decision={lastResult.decision} /> : 'Peserta baru'],
                            ]}
                        />
                        <p className="mt-4 mb-2 text-sm font-semibold text-navy">Rute stasiun</p>
                        <StationChips stations={visit.stations ?? []} />
                    </Panel>

                    <Panel title="Antropometri (Front Office)">
                        <AnthropometrySummary data={measurements ?? null} gender={visit.patient.gender} measuredBy={measuredBy} />
                    </Panel>

                    {nextVisits.length > 0 && (
                        <Panel title="Antrean berikutnya">
                            <ul className="divide-y divide-slate-100">
                                {nextVisits.map((next) => (
                                    <li key={next.id}>
                                        <Link href={`/cms/poli-mcu/pemeriksaan/${next.id}`} className="flex items-center gap-3 py-2.5 text-sm hover:text-primary">
                                            <QueueNumber value={next.queueNumber} />
                                            <span className="min-w-0 flex-1 truncate font-medium text-navy">{next.patient.name}</span>
                                            <span className="text-xs text-slate-500">{durationSince(next.registeredAt)}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                </aside>

                <ExaminationForm key={visit.id} visit={visit} initial={examination} sections={sections} teeth={teeth} exposureOptions={exposureOptions} />
            </div>
        </CmsLayout>
    );
}

type ExaminationFormProps = { visit: Visit; initial: ExaminationData; sections: FormSection[]; teeth: number[]; exposureOptions: string[] };

function ExaminationForm({ visit, initial, sections, teeth, exposureOptions }: ExaminationFormProps) {
    const form = useForm<ExaminationData>(initial);
    const errors = form.errors as Record<string, string | undefined>;
    const field = (group: FormSection['group']) => (group === 'anamnesis' ? 'anamnesis' : 'physical_exam');

    function setAnswers(group: FormSection['group'], answers: Answers) {
        form.setData(field(group), answers);
    }

    function setAnswer(group: FormSection['group'], key: string, answer: Partial<Answer>) {
        const current = form.data[field(group)];
        setAnswers(group, { ...current, [key]: { ...(current[key] ?? { value: null, side: null, note: null }), ...answer } });
    }

    function submit() {
        form.put(`/cms/poli-mcu/pemeriksaan/${visit.id}`, {
            preserveScroll: true,
            onError: (fieldErrors) => {
                // Error item formulir berbentuk "physical_exam.<item>.value"; gulir ke item pertama yang bermasalah.
                const itemKey = Object.keys(fieldErrors)[0]?.split('.')[1];
                if (itemKey) document.getElementById(`field-${itemKey}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            },
        });
    }

    const renderSection = (section: FormSection, extra?: ReactNode) => (
        <ExamSection
            key={section.key}
            section={section}
            answers={form.data[field(section.group)]}
            errors={errors}
            errorPrefix={field(section.group)}
            onAnswer={(key, answer) => setAnswer(section.group, key, answer)}
            onAllNormal={(answers) => setAnswers(section.group, answers)}
        >
            {extra}
        </ExamSection>
    );

    const anamnesisSections = sections.filter((section) => section.group === 'anamnesis');
    const physicalSections = sections.filter((section) => section.group === 'physical');

    return (
        <div className="space-y-6">
            <div className="rounded-2xl border border-line bg-white shadow-sm">
                <h2 className="rounded-t-2xl bg-primary px-5 py-3 text-base font-bold text-white">A. Anamnesa</h2>
                <div className="space-y-6 p-5">
                    {anamnesisSections.map((section) =>
                        renderSection(
                            section,
                            section.key === 'keluhan' && (
                                <FormField id="complaint" label={<>Keluhan lain<RequirementTag optional /></>} error={form.errors.complaint}>
                                    <input id="complaint" value={form.data.complaint} onChange={(event) => form.setData('complaint', event.target.value)} placeholder="Kosongkan bila tidak ada" className={inputClass(form.errors.complaint)} />
                                </FormField>
                            ),
                        ),
                    )}

                    <SectionShell title="Anamnesa Okupasi" note="Paparan dipilih otomatis dari jabatan & area kerja peserta.">
                        <div className="space-y-4">
                            <FormField id="exposures" label={<>Paparan di tempat kerja<RequirementTag optional /></>} error={form.errors.exposures}>
                                <PillToggleList options={exposureOptions} selected={form.data.exposures} onChange={(values) => form.setData('exposures', values)} />
                            </FormField>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField id="ppe_usage" label={<>Penggunaan APD<RequirementTag optional={false} /></>} error={form.errors.ppe_usage}>
                                    <Segmented size="sm" value={form.data.ppe_usage} options={['Selalu', 'Kadang', 'Tidak'].map((value) => ({ value, label: value }))} onChange={(value) => form.setData('ppe_usage', value)} />
                                </FormField>
                                <FormField id="work_accident" label={<>Riwayat kecelakaan kerja<RequirementTag optional={false} /></>} error={form.errors.work_accident}>
                                    <Segmented size="sm" value={form.data.work_accident} options={['Tidak', 'Ya'].map((value) => ({ value, label: value }))} onChange={(value) => form.setData('work_accident', value)} />
                                </FormField>
                            </div>
                        </div>
                    </SectionShell>
                </div>
            </div>

            <div className="rounded-2xl border border-line bg-white shadow-sm">
                <h2 className="rounded-t-2xl bg-primary px-5 py-3 text-base font-bold text-white">B. Pemeriksaan Fisik</h2>
                <div className="space-y-6 p-5">
                    {physicalSections.map((section, index) =>
                        renderSection(
                            { ...section, title: `${index + 1}. ${section.title}` },
                            section.key === 'gigi' && (
                                <Odontogram teeth={teeth} values={form.data.odontogram} onChange={(odontogram) => form.setData('odontogram', odontogram)} />
                            ),
                        ),
                    )}

                    <SectionShell title={`${physicalSections.length + 1}. Lainnya`} optional>
                        <div className="grid gap-4 sm:grid-cols-[1fr_220px]">
                            <FormField id="other_notes" label={<>Catatan lain<RequirementTag optional /></>} error={form.errors.other_notes}>
                                <textarea id="other_notes" rows={3} value={form.data.other_notes} onChange={(event) => form.setData('other_notes', event.target.value)} className={inputClass(form.errors.other_notes)} />
                            </FormField>
                            <FormField id="control_date" label={<>Tgl. kontrol<RequirementTag optional /></>} error={form.errors.control_date}>
                                <input id="control_date" type="date" value={form.data.control_date} onChange={(event) => form.setData('control_date', event.target.value)} className={inputClass(form.errors.control_date)} />
                                <p className="text-xs text-slate-500">Isi bila ada rencana kontrol.</p>
                            </FormField>
                        </div>
                    </SectionShell>
                </div>
            </div>

            <div className="sticky bottom-3 z-10 flex flex-col gap-2 rounded-2xl border border-line bg-white/95 p-3 shadow-lg backdrop-blur sm:bottom-4 sm:flex-row sm:items-center sm:justify-between sm:gap-3 sm:px-5 sm:py-4">
                <p className="text-xs text-slate-500">
                    {Object.keys(form.errors).length > 0 ? (
                        <span className="font-semibold text-red-600">Ada isian wajib yang belum lengkap.</span>
                    ) : (
                        <span className="max-sm:hidden">Temuan tidak normal ikut ke resume & usulan Fit to Work.</span>
                    )}
                </p>
                <button type="button" disabled={form.processing} onClick={submit} className={cn(buttonClass.primary, 'max-sm:w-full')}>
                    {form.processing ? <LoaderCircle size={16} className="animate-spin" /> : <CheckCircle2 size={16} />}
                    Simpan & kirim ke stasiun berikut
                </button>
            </div>
        </div>
    );
}

/** Kerangka satu bagian formulir: judul berwarna, penanda opsional, catatan. */
function SectionShell({ title, optional = false, note, action, children }: { title: string; optional?: boolean; note?: string | null; action?: ReactNode; children: ReactNode }) {
    return (
        <section className="overflow-hidden rounded-xl border border-line">
            <header className="flex flex-wrap items-center gap-2 bg-primary-soft px-4 py-2.5">
                <h3 className="text-sm font-bold text-navy">
                    {title}
                    {optional && <RequirementTag optional />}
                </h3>
                {action && <div className="ml-auto">{action}</div>}
            </header>
            {note && <p className="border-b border-line bg-amber-50/60 px-4 py-2 text-xs text-amber-800">{note}</p>}
            <div className="p-4">{children}</div>
        </section>
    );
}

type ExamSectionProps = {
    section: FormSection;
    answers: Answers;
    errors: Record<string, string | undefined>;
    errorPrefix: string;
    onAnswer: (key: string, answer: Partial<Answer>) => void;
    onAllNormal: (answers: Answers) => void;
    children?: ReactNode;
};

function ExamSection({ section, answers, errors, errorPrefix, onAnswer, onAllNormal, children }: ExamSectionProps) {
    const normalItems = section.items.filter((item) => item.normal !== null);
    const isAllNormal = normalItems.every((item) => {
        const value = answers[item.key]?.value ?? null;
        return item.optional ? value === null || value === item.normal : value === item.normal;
    });

    function markAllNormal() {
        const next = { ...answers };
        normalItems.forEach((item) => {
            if (!item.optional || next[item.key]?.value) next[item.key] = { ...next[item.key], value: item.normal, side: null, note: null };
        });
        onAllNormal(next);
    }

    // Ceklis "semua normal" di tingkat bagian hanya bila isinya 2 item atau lebih.
    const allNormalCheckbox = normalItems.length >= 2 && (
        <label className="flex cursor-pointer items-center gap-2 text-xs font-semibold text-primary">
            <input type="checkbox" checked={isAllNormal} onChange={(event) => event.target.checked && markAllNormal()} className="h-4 w-4 accent-primary" />
            Semua normal
        </label>
    );

    return (
        <SectionShell title={section.title} optional={section.optional} note={section.note} action={allNormalCheckbox}>
            <div className="grid gap-x-8 gap-y-1 lg:grid-cols-2">
                {section.items.map((item) => (
                    <ExamItem key={item.key} item={item} answer={answers[item.key]} error={errors[`${errorPrefix}.${item.key}.value`]} onChange={(answer) => onAnswer(item.key, answer)} sectionOptional={section.optional} />
                ))}
            </div>
            {children && <div className="mt-4 border-t border-dashed border-line pt-4">{children}</div>}
        </SectionShell>
    );
}

function ExamItem({ item, answer, error, onChange, sectionOptional }: { item: FormItem; answer: Answer | undefined; error?: string; onChange: (answer: Partial<Answer>) => void; sectionOptional: boolean }) {
    const value = answer?.value ?? null;
    const isAbnormal = value !== null && item.normal !== null && value !== item.normal;

    return (
        <div id={`field-${item.key}`} className={cn('border-b border-dashed border-line py-2', isAbnormal && 'bg-amber-50/50')}>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                <span className="w-40 shrink-0 text-sm text-slate-700">
                    {item.label}
                    {item.optional && !sectionOptional && <RequirementTag optional />}
                </span>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1" role="radiogroup" aria-label={item.label}>
                    {item.options.map((option) => (
                        <label key={option} className="flex cursor-pointer items-center gap-1.5 text-sm text-slate-600">
                            <input type="radio" name={item.key} checked={value === option} onChange={() => onChange({ value: option, ...(option === item.normal ? { side: null, note: null } : {}) })} className="h-3.5 w-3.5 accent-primary" />
                            {option}
                        </label>
                    ))}
                    {item.optional && value !== null && (
                        <button type="button" onClick={() => onChange({ value: null, side: null, note: null, ...(item.acuity ? { right: null, left: null, glasses: null } : {}) })} className="text-xs text-slate-400 hover:text-red-500">
                            kosongkan
                        </button>
                    )}
                </div>
            </div>

            {item.acuity && value !== null && <AcuityFields answer={answer} onChange={onChange} />}

            {isAbnormal && (
                <div className="mt-2 flex flex-wrap items-center gap-3 pl-0 sm:pl-44">
                    {item.sides && !item.acuity && (
                        <div className="flex flex-wrap gap-3" role="radiogroup" aria-label={`Sisi ${item.label}`}>
                            {SIDES.map((side) => (
                                <label key={side} className="flex cursor-pointer items-center gap-1.5 text-xs text-slate-600">
                                    <input type="radio" name={`${item.key}-side`} checked={answer?.side === side} onChange={() => onChange({ side })} className="h-3.5 w-3.5 accent-primary" />
                                    {side}
                                </label>
                            ))}
                        </div>
                    )}
                    <input value={answer?.note ?? ''} onChange={(event) => onChange({ note: event.target.value })} placeholder="Keterangan (opsional)" className={inputClass(undefined, 'min-w-48 flex-1 py-1.5 text-xs')} />
                </div>
            )}

            {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
        </div>
    );
}

/** Ketajaman penglihatan kanan/kiri (mis. 6/6) & pemakaian kacamata, untuk jawaban normal maupun kelainan. */
function AcuityFields({ answer, onChange }: { answer: Answer | undefined; onChange: (answer: Partial<Answer>) => void }) {
    return (
        <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2 pl-0 sm:pl-44">
            {(
                [
                    ['right', 'Kanan'],
                    ['left', 'Kiri'],
                ] as const
            ).map(([field, label]) => (
                <label key={field} className="flex items-center gap-2 text-xs text-slate-600">
                    {label}
                    <input value={answer?.[field] ?? ''} onChange={(event) => onChange({ [field]: event.target.value })} placeholder="6/6" maxLength={20} className={inputClass(undefined, 'w-24! py-1.5! text-xs!')} />
                </label>
            ))}
            <div className="flex items-center gap-3 text-xs text-slate-600" role="radiogroup" aria-label="Kacamata">
                Kacamata
                {['Tidak', 'Ya'].map((option) => (
                    <label key={option} className="flex cursor-pointer items-center gap-1.5">
                        <input type="radio" checked={answer?.glasses === option} onChange={() => onChange({ glasses: option })} className="h-3.5 w-3.5 accent-primary" />
                        {option}
                    </label>
                ))}
            </div>
        </div>
    );
}

/** Odontogram sederhana: kode per gigi (C karies, M hilang, F tambalan, R sisa akar). */
function Odontogram({ teeth, values, onChange }: { teeth: number[]; values: Record<string, string>; onChange: (values: Record<string, string>) => void }) {
    const rows = [teeth.slice(0, 16), teeth.slice(16)];

    return (
        <div>
            <p className="mb-2 text-sm font-semibold text-navy">
                Odontogram
                <RequirementTag optional />
            </p>
            <div className="overflow-x-auto">
                <div className="inline-block space-y-2">
                    {rows.map((row, index) => (
                        <div key={index} className="flex gap-1">
                            {row.map((tooth, position) => (
                                <label key={tooth} className={cn('flex w-9 flex-col items-center gap-1', position === 8 && 'ml-3')}>
                                    <span className="text-[10px] font-semibold text-slate-400">{tooth}</span>
                                    <input
                                        value={values[tooth] ?? ''}
                                        maxLength={3}
                                        onChange={(event) => onChange({ ...values, [tooth]: event.target.value.toUpperCase() })}
                                        className="h-8 w-9 rounded-md border border-line text-center text-xs font-bold text-navy uppercase outline-none focus:border-primary"
                                    />
                                </label>
                            ))}
                        </div>
                    ))}
                </div>
            </div>
            <p className="mt-2 text-xs text-slate-500">Kanan pasien di kiri layar. Kode: C karies · M hilang · F tambalan · R sisa akar. Kosongkan gigi yang normal.</p>
        </div>
    );
}
