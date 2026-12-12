import { Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Lock, LoaderCircle, Pencil, PlayCircle } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';

import { AnthropometrySummary } from '@/components/cms/anthropometry';
import { IdentityGate, visitIdentity } from '@/components/cms/identity-gate';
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
    /** Rincian kecelakaan kerja; hanya dikirim & disimpan bila work_accident = "Ya". */
    work_accident_details: AccidentDetails;
    complaint: string;
    anamnesis: Answers;
    physical_exam: Answers;
    odontogram: Record<string, string>;
    other_notes: string;
    control_date: string;
    /** Ukur ulang tensi oleh dokter (patokan utama); kosong = memakai hasil FO. */
    doctor_systolic: string;
    doctor_diastolic: string;
    /** Wajib saat mengubah pemeriksaan yang sudah selesai (revisi). */
    revision_reason?: string;
};

type AccidentDetails = { date: string; place: string; type: string; body_part: string; outcome: string; days_off: string; description: string };
type AccidentOptions = { types: string[]; outcomes: string[] };

type ExaminationProps = {
    visit: Visit | null;
    photo?: string | null;
    measurements?: Measurements | null;
    measuredBy?: string | null;
    /** Tensi hasil FO bila dokter sudah mengukur ulang. */
    foBloodPressure?: string | null;
    examination?: ExaminationData;
    sections?: FormSection[];
    teeth?: number[];
    lastResult?: { decision: FitStatus; label: string; date: string } | null;
    nextVisits: Visit[];
    /** Unit penunjang tempat pasien sedang diperiksa (pemeriksaan dokter belum bisa dimulai). */
    busyAt?: string | null;
    exposureOptions?: string[];
    accidentOptions?: AccidentOptions;
    /** Status stasiun Pemeriksaan Fisik: pemeriksaan dimulai lewat tombol, bukan saat halaman dibuka. */
    physical?: { status: string | null; performedBy: string | null; startedAt: string | null };
    /** Sertifikat sudah terbit: pemeriksaan dokter hanya bisa dibaca. */
    isLocked?: boolean;
    /** Pemeriksaan fisik sudah selesai: bisa diubah sebagai revisi beralasan. */
    canRevise?: boolean;
};

const SIDES = ['Kanan', 'Kiri', 'Kanan & Kiri'];

/**
 * Pemeriksaan Poli MCU dengan susunan formulir lama klinik.
 * Item wajib sudah terisi nilai normal — dokter cukup mengubah yang tidak normal.
 */
export default function Examination({ visit, photo, measurements, measuredBy, foBloodPressure, examination, sections, teeth, lastResult, nextVisits, exposureOptions, accidentOptions = { types: [], outcomes: [] }, busyAt, physical, isLocked = false, canRevise = false }: ExaminationProps) {
    const doctorName = usePage().props.auth.cms?.name ?? null;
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
            <IdentityGate identity={visitIdentity(visit, photo)} confirmKey={`mcu:${visit.id}`} enabled={!isLocked}>
                {busyAt && (
                    <p className="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        Pasien ini belum bisa diperiksa: <b>{busyAt}</b>. Tunggu sebentar, atau periksa pasien lain dulu.
                    </p>
                )}
                <StartBanner visitId={visit.id} physical={physical} isLocked={isLocked} canRevise={canRevise} doctorName={doctorName} isBusy={Boolean(busyAt)} />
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
                            {foBloodPressure && <p className="mt-2 text-xs text-slate-500">Tensi diukur ulang dokter · hasil FO {foBloodPressure} mmHg</p>}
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

                    <ExaminationForm
                        key={visit.id}
                        visit={visit}
                        initial={examination}
                        sections={sections}
                        teeth={teeth}
                        exposureOptions={exposureOptions}
                        accidentOptions={accidentOptions}
                        canSave={!isLocked && physical?.status === 'IN_PROGRESS'}
                        busyAt={busyAt ?? null}
                        isLocked={isLocked}
                        canRevise={canRevise}
                    />
                </div>
            </IdentityGate>
        </CmsLayout>
    );
}

/**
 * Status pemeriksaan & tombol "Mulai periksa". Membuka halaman tidak mengubah status pasien;
 * status baru berubah saat dokter menekan tombol (nama dokter dan jam mulai tercatat).
 */
function StartBanner({ visitId, physical, isLocked, canRevise, doctorName, isBusy }: { visitId: string; physical?: ExaminationProps['physical']; isLocked: boolean; canRevise: boolean; doctorName: string | null; isBusy: boolean }) {
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [processing, setProcessing] = useState(false);

    function start(takeOver = false) {
        router.post(`/cms/poli-mcu/pemeriksaan/${visitId}/mulai`, takeOver ? { take_over: true } : {}, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
        });
    }

    if (isLocked || canRevise) {
        return (
            <p className="mb-4 flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                <Lock size={16} />
                {isLocked
                    ? 'Sertifikat sudah terbit. Untuk mengubah, tekan "Ubah (revisi)" di bawah dan isi alasannya; resume akan ditandai perlu ditinjau ulang.'
                    : 'Pemeriksaan fisik sudah selesai. Untuk mengubah, tekan "Ubah (revisi)" di bawah dan isi alasannya.'}
            </p>
        );
    }

    const status = physical?.status;
    const takenByOther = status === 'IN_PROGRESS' && physical?.performedBy && physical.performedBy !== doctorName;

    if (status === 'IN_PROGRESS' && !takenByOther) {
        return null;
    }

    return (
        <div className="mb-4 flex flex-col gap-3 rounded-xl border border-primary/30 bg-primary-soft px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
            <div className="text-sm text-navy">
                {takenByOther ? (
                    <>
                        Pasien ini <b>sedang diperiksa oleh {physical?.performedBy}</b>. Ambil alih hanya bila dokter tersebut tidak melanjutkan.
                    </>
                ) : (
                    <>Pasien belum dipanggil. Tekan <b>Mulai periksa</b> saat pasien sudah di ruang dokter.</>
                )}
                {errors.start && <p className="mt-1 font-semibold text-red-600">{errors.start}</p>}
            </div>
            <button
                type="button"
                disabled={processing || isBusy}
                onClick={() => (takenByOther ? window.confirm(`Ambil alih pemeriksaan dari ${physical?.performedBy}?`) && start(true) : start())}
                className={cn(buttonClass.primary, 'shrink-0')}
            >
                {processing ? <LoaderCircle size={16} className="animate-spin" /> : <PlayCircle size={16} />}
                {takenByOther ? 'Ambil alih' : 'Mulai periksa'}
            </button>
        </div>
    );
}

type ExaminationFormProps = { visit: Visit; initial: ExaminationData; sections: FormSection[]; teeth: number[]; exposureOptions: string[]; accidentOptions: AccidentOptions; canSave: boolean; isLocked: boolean; canRevise: boolean; busyAt: string | null };

function ExaminationForm({ visit, initial, sections, teeth, exposureOptions, accidentOptions, canSave: canSaveNew, isLocked, canRevise, busyAt }: ExaminationFormProps) {
    const [starting, setStarting] = useState(false);
    const [revising, setRevising] = useState(false);
    const canSave = canSaveNew || revising;
    const form = useForm<ExaminationData>({ ...initial, revision_reason: '' });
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
        form.transform(({ revision_reason, ...data }) => (revising ? { ...data, revision_reason } : data));
        form.put(`/cms/poli-mcu/pemeriksaan/${visit.id}`, {
            onSuccess: () => {
                setRevising(false);
                form.setData('revision_reason', '');
            },
            preserveScroll: true,
            onError: (fieldErrors) => {
                // Error item formulir berbentuk "physical_exam.<item>.value"; gulir ke item pertama yang bermasalah.
                const firstKey = Object.keys(fieldErrors)[0] ?? '';
                const itemKey = firstKey.startsWith('work_accident_details.') ? 'work_accident_details' : firstKey.split('.')[1];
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
                            {form.data.work_accident === 'Ya' && (
                                <AccidentForm
                                    details={form.data.work_accident_details}
                                    options={accidentOptions}
                                    errors={errors}
                                    onChange={(changes) => form.setData('work_accident_details', { ...form.data.work_accident_details, ...changes })}
                                />
                            )}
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
                        <div className="mb-4 grid gap-4 sm:grid-cols-2">
                            <FormField id="doctor_systolic" label={<>Ukur ulang tensi · sistolik (mmHg)<RequirementTag optional /></>} error={errors.doctor_systolic}>
                                <input id="doctor_systolic" type="number" inputMode="numeric" value={form.data.doctor_systolic} onChange={(event) => form.setData('doctor_systolic', event.target.value)} className={inputClass(errors.doctor_systolic)} />
                            </FormField>
                            <FormField id="doctor_diastolic" label={<>Diastolik (mmHg)<RequirementTag optional /></>} error={errors.doctor_diastolic}>
                                <input id="doctor_diastolic" type="number" inputMode="numeric" value={form.data.doctor_diastolic} onChange={(event) => form.setData('doctor_diastolic', event.target.value)} className={inputClass(errors.doctor_diastolic)} />
                            </FormField>
                            <p className="text-xs text-slate-500 sm:col-span-2">Bila diisi, tensi dokter menjadi patokan resume; hasil pengukuran FO tetap tersimpan sebagai pembanding.</p>
                        </div>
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
                        <span className="font-semibold text-red-600">{errors.start ?? 'Ada isian wajib yang belum lengkap.'}</span>
                    ) : revising ? (
                        <span>Mode revisi: ubah isian yang salah, isi alasan, lalu simpan.</span>
                    ) : isLocked ? (
                        <span>Sertifikat sudah terbit — ubah lewat revisi.</span>
                    ) : canRevise ? (
                        <span>Pemeriksaan sudah selesai — ubah lewat revisi.</span>
                    ) : !canSave && busyAt ? (
                        <span className="font-semibold text-amber-700">Pasien belum bisa diperiksa: {busyAt}.</span>
                    ) : !canSave ? (
                        <span>Tekan Mulai periksa saat pasien sudah di ruang dokter.</span>
                    ) : (
                        <span className="max-sm:hidden">Temuan tidak normal ikut ke resume & usulan Fit to Work.</span>
                    )}
                </p>
                {canRevise && !revising ? (
                    <button type="button" onClick={() => setRevising(true)} className={cn(buttonClass.secondary, 'max-sm:w-full')}>
                        <Pencil size={16} />
                        Ubah (revisi)
                    </button>
                ) : revising ? (
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <input
                            value={form.data.revision_reason ?? ''}
                            onChange={(event) => form.setData('revision_reason', event.target.value)}
                            placeholder="Alasan revisi (wajib)"
                            maxLength={500}
                            className={inputClass(errors.revision_reason, 'sm:w-72')}
                        />
                        <button type="button" onClick={() => { setRevising(false); form.reset(); }} className={cn(buttonClass.secondary, 'max-sm:w-full')}>
                            Batal
                        </button>
                        <button type="button" disabled={form.processing} onClick={submit} className={cn(buttonClass.primary, 'max-sm:w-full')}>
                            {form.processing ? <LoaderCircle size={16} className="animate-spin" /> : <CheckCircle2 size={16} />}
                            Simpan revisi
                        </button>
                    </div>
                ) : !canSave && !isLocked ? (
                    // Kunci Pasien: tombol Mulai periksa juga ada di bar bawah, nonaktif bila pasien sedang di unit lain.
                    <button
                        type="button"
                        disabled={starting || Boolean(busyAt)}
                        onClick={() =>
                            router.post(`/cms/poli-mcu/pemeriksaan/${visit.id}/mulai`, {}, { preserveScroll: true, onStart: () => setStarting(true), onFinish: () => setStarting(false) })
                        }
                        className={cn(buttonClass.primary, 'max-sm:w-full')}
                    >
                        {starting ? <LoaderCircle size={16} className="animate-spin" /> : <PlayCircle size={16} />}
                        Mulai periksa
                    </button>
                ) : (
                    <button type="button" disabled={form.processing || !canSave} onClick={submit} className={cn(buttonClass.primary, 'max-sm:w-full')}>
                        {form.processing ? <LoaderCircle size={16} className="animate-spin" /> : <CheckCircle2 size={16} />}
                        Simpan & kirim ke stasiun berikut
                    </button>
                )}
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

/** Form isian kecelakaan kerja, tampil bila riwayat kecelakaan kerja dijawab "Ya". */
function AccidentForm({ details, options, errors, onChange }: { details: AccidentDetails; options: AccidentOptions; errors: Record<string, string | undefined>; onChange: (changes: Partial<AccidentDetails>) => void }) {
    const error = (key: keyof AccidentDetails) => errors[`work_accident_details.${key}`];

    return (
        <div id="field-work_accident_details" className="rounded-xl border border-amber-200 bg-amber-50/50 p-4">
            <p className="mb-3 text-sm font-semibold text-navy">Rincian kecelakaan kerja</p>
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField id="accident_date" label={<>Waktu kejadian<RequirementTag optional={false} /></>} error={error('date')}>
                    <input id="accident_date" value={details.date} onChange={(event) => onChange({ date: event.target.value })} placeholder="mis. Maret 2023" maxLength={50} className={inputClass(error('date'))} />
                </FormField>
                <FormField id="accident_place" label={<>Tempat / perusahaan<RequirementTag optional /></>} error={error('place')}>
                    <input id="accident_place" value={details.place} onChange={(event) => onChange({ place: event.target.value })} maxLength={150} className={inputClass(error('place'))} />
                </FormField>
                <FormField id="accident_type" label={<>Jenis kecelakaan<RequirementTag optional={false} /></>} error={error('type')}>
                    <select id="accident_type" value={details.type} onChange={(event) => onChange({ type: event.target.value })} className={inputClass(error('type'))}>
                        <option value="">Pilih jenis</option>
                        {options.types.map((option) => (
                            <option key={option} value={option}>
                                {option}
                            </option>
                        ))}
                    </select>
                </FormField>
                <FormField id="accident_body_part" label={<>Bagian tubuh yang cedera<RequirementTag optional={false} /></>} error={error('body_part')}>
                    <input id="accident_body_part" value={details.body_part} onChange={(event) => onChange({ body_part: event.target.value })} placeholder="mis. tangan kanan" maxLength={150} className={inputClass(error('body_part'))} />
                </FormField>
                <FormField id="accident_outcome" label={<>Akibat<RequirementTag optional={false} /></>} error={error('outcome')}>
                    <select id="accident_outcome" value={details.outcome} onChange={(event) => onChange({ outcome: event.target.value })} className={inputClass(error('outcome'))}>
                        <option value="">Pilih akibat</option>
                        {options.outcomes.map((option) => (
                            <option key={option} value={option}>
                                {option}
                            </option>
                        ))}
                    </select>
                </FormField>
                <FormField id="accident_days_off" label={<>Lama tidak bekerja (hari)<RequirementTag optional /></>} error={error('days_off')}>
                    <input id="accident_days_off" type="number" inputMode="numeric" min={0} value={details.days_off} onChange={(event) => onChange({ days_off: event.target.value })} className={inputClass(error('days_off'))} />
                </FormField>
                <div className="sm:col-span-2">
                    <FormField id="accident_description" label={<>Kronologi singkat<RequirementTag optional /></>} error={error('description')}>
                        <textarea id="accident_description" rows={2} value={details.description} onChange={(event) => onChange({ description: event.target.value })} maxLength={1000} className={inputClass(error('description'))} />
                    </FormField>
                </div>
            </div>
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
