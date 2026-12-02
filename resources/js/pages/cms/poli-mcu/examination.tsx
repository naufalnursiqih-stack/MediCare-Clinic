import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, CheckCircle2, Eye, LoaderCircle } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { AutoBox, EmptyState, FitBadge, PillToggleList, QueueNumber, Segmented, StationChips } from '@/components/cms/clinic-ui';
import { DetailList, Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { bloodPressureCategory, bmiCategory, durationSince, genderLabel, waistLimit, workAreaLabel } from '@/lib/clinic';
import { cn } from '@/lib/utils';
import type { FitStatus, Visit } from '@/types/clinic';

type ExaminationData = {
    height_cm: string | number | null;
    weight_kg: string | number | null;
    waist_cm: string | number | null;
    systolic: string | number | null;
    diastolic: string | number | null;
    pulse: string | number | null;
    respiration: string | number | null;
    temperature: string | number | null;
    exposures: string[];
    ppe_usage: string;
    work_accident: string;
    smoking: string;
    alcohol: string;
    medical_history: string[];
    complaint: string;
    physical_findings: Record<string, string>;
};

type ExaminationProps = {
    visit: Visit | null;
    examination?: ExaminationData;
    heightFromPrevious?: boolean;
    lastResult?: { decision: FitStatus; label: string; date: string } | null;
    nextVisits: Visit[];
    options?: { exposures: string[]; medicalHistory: string[]; systems: string[] };
};

const STEPS = ['Triage & Antropometri', 'Anamnesa Okupasi', 'Pemeriksaan Fisik'];

const toneClass = { good: 'bg-emerald-50 text-emerald-700', warn: 'bg-amber-50 text-amber-700', crit: 'bg-red-50 text-red-700' };

/**
 * Pemeriksaan Poli MCU 3 langkah dalam satu layar.
 * Isi yang tidak normal saja — sisanya otomatis tercatat normal.
 */
export default function Examination({ visit, examination, heightFromPrevious, lastResult, nextVisits, options }: ExaminationProps) {
    if (!visit || !examination || !options) {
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
        <CmsLayout title="Pemeriksaan Poli MCU" description="Isi yang tidak normal saja — sisanya otomatis tercatat normal.">
            <div className="grid gap-6 xl:grid-cols-[320px_1fr]">
                <div className="space-y-6">
                    <Panel>
                        <p className="text-lg font-bold text-navy">{visit.patient.name}</p>
                        <p className="text-xs text-slate-500">
                            RM {visit.patient.medicalRecordNumber ?? '-'} · {visit.patient.age ?? '-'} th · {genderLabel(visit.patient.gender)}
                        </p>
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

                    <Panel title="Antrean berikutnya">
                        {nextVisits.length === 0 ? (
                            <p className="text-sm text-slate-500">Tidak ada antrean lain.</p>
                        ) : (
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
                        )}
                    </Panel>
                </div>

                <ExaminationForm key={visit.id} visit={visit} initial={examination} heightFromPrevious={!!heightFromPrevious} options={options} />
            </div>
        </CmsLayout>
    );
}

function ExaminationForm({ visit, initial, heightFromPrevious, options }: { visit: Visit; initial: ExaminationData; heightFromPrevious: boolean; options: NonNullable<ExaminationProps['options']> }) {
    const [step, setStep] = useState(0);
    const form = useForm<ExaminationData>({ ...initial, physical_findings: { ...initial.physical_findings } });

    function submit() {
        form.put(`/cms/poli-mcu/pemeriksaan/${visit.id}`, {
            onError: (errors) => {
                const triageFields = ['height_cm', 'weight_kg', 'waist_cm', 'systolic', 'diastolic', 'pulse', 'respiration', 'temperature'];
                if (Object.keys(errors).some((field) => triageFields.includes(field))) setStep(0);
            },
        });
    }

    const stepContent = [
        <TriageStep key="triage" form={form} gender={visit.patient.gender} heightFromPrevious={heightFromPrevious} />,
        <AnamnesisStep key="anamnesis" form={form} visit={visit} options={options} />,
        <PhysicalStep key="physical" form={form} systems={options.systems} />,
    ];

    return (
        <div className="rounded-2xl border border-line bg-white shadow-sm">
            <div className="grid grid-cols-3 border-b border-line">
                {STEPS.map((label, index) => (
                    <button
                        key={label}
                        type="button"
                        onClick={() => setStep(index)}
                        className={cn(
                            'flex items-center gap-2 px-4 py-3 text-left text-sm font-semibold transition',
                            index === step ? 'border-b-2 border-primary text-primary' : 'text-slate-500 hover:text-navy',
                        )}
                    >
                        <span className={cn('flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs', index < step ? 'bg-emerald-500 text-white' : index === step ? 'bg-primary text-white' : 'bg-slate-100')}>
                            {index + 1}
                        </span>
                        <span className="hidden sm:inline">{label}</span>
                    </button>
                ))}
            </div>

            <div className="p-5 sm:p-6">{stepContent[step]}</div>

            <div className="flex items-center justify-between gap-3 border-t border-line px-5 py-4">
                <span className="text-xs text-slate-500">Langkah {step + 1} dari 3</span>
                <div className="flex gap-2">
                    {step > 0 && (
                        <button type="button" onClick={() => setStep(step - 1)} className={buttonClass.secondary}>
                            <ArrowLeft size={16} />
                            Kembali
                        </button>
                    )}
                    {step < 2 ? (
                        <button type="button" onClick={() => setStep(step + 1)} className={buttonClass.primary}>
                            Lanjut
                            <ArrowRight size={16} />
                        </button>
                    ) : (
                        <button type="button" disabled={form.processing} onClick={submit} className={buttonClass.primary}>
                            {form.processing ? <LoaderCircle size={16} className="animate-spin" /> : <CheckCircle2 size={16} />}
                            Simpan & kirim ke stasiun berikut
                        </button>
                    )}
                </div>
            </div>
        </div>
    );
}

type FormHelper = ReturnType<typeof useForm<ExaminationData>>;

function NumberField({ form, name, label, unit, hint }: { form: FormHelper; name: keyof ExaminationData; label: string; unit: string; hint?: ReactNode }) {
    return (
        <FormField id={name} label={label} error={form.errors[name]}>
            <div className="relative">
                <input
                    id={name}
                    type="number"
                    step="any"
                    value={(form.data[name] as string | number | null) ?? ''}
                    onChange={(event) => form.setData(name, event.target.value as never)}
                    className={inputClass(form.errors[name], 'pr-14 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none')}
                />
                <span className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-slate-400">{unit}</span>
            </div>
            {hint}
        </FormField>
    );
}

function TriageStep({ form, gender, heightFromPrevious }: { form: FormHelper; gender: string | null; heightFromPrevious: boolean }) {
    const height = Number(form.data.height_cm);
    const weight = Number(form.data.weight_kg);
    const waist = Number(form.data.waist_cm);
    const systolic = Number(form.data.systolic);
    const diastolic = Number(form.data.diastolic);
    const pulse = Number(form.data.pulse);

    const badge = (label: string, tone: keyof typeof toneClass) => <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', toneClass[tone])}>{label}</span>;
    const bmi = height && weight ? weight / (height / 100) ** 2 : null;

    return (
        <div className="grid gap-6 2xl:grid-cols-[1fr_300px]">
            <div className="space-y-5">
                <p className="text-sm font-semibold text-navy">Antropometri</p>
                <div className="grid gap-4 sm:grid-cols-3">
                    <NumberField form={form} name="height_cm" label="Tinggi badan" unit="cm" hint={heightFromPrevious && <p className="text-xs text-accent-dark">dari MCU sebelumnya</p>} />
                    <NumberField form={form} name="weight_kg" label="Berat badan" unit="kg" />
                    <NumberField form={form} name="waist_cm" label="Lingkar perut" unit="cm" />
                </div>
                <p className="text-sm font-semibold text-navy">Tanda vital</p>
                <div className="grid gap-4 sm:grid-cols-3">
                    <NumberField form={form} name="systolic" label="Sistolik" unit="mmHg" />
                    <NumberField form={form} name="diastolic" label="Diastolik" unit="mmHg" />
                    <NumberField form={form} name="pulse" label="Nadi" unit="x/mnt" />
                    <NumberField form={form} name="respiration" label="Napas" unit="x/mnt" />
                    <NumberField form={form} name="temperature" label="Suhu" unit="°C" />
                </div>
            </div>

            <div>
                <p className="mb-2 text-sm font-semibold text-navy">Dihitung otomatis</p>
                <AutoBox
                    rows={[
                        ['IMT', bmi ? <span key="bmi">{bmi.toFixed(1).replace('.', ',')} {badge(bmiCategory(bmi).label, bmiCategory(bmi).tone)}</span> : 'isi TB & BB'],
                        ['Lingkar perut', waist ? (waist >= waistLimit(gender) ? badge(`Obesitas sentral (≥ ${waistLimit(gender)})`, 'warn') : badge('Normal', 'good')) : '-'],
                        ['Tekanan darah', systolic && diastolic ? <span key="td">{systolic}/{diastolic} {badge(bloodPressureCategory(systolic, diastolic).label, bloodPressureCategory(systolic, diastolic).tone)}</span> : 'isi sistolik & diastolik'],
                        ['Nadi', pulse ? (pulse > 100 ? badge('Takikardi', 'warn') : pulse < 60 ? badge('Bradikardi', 'warn') : badge('Normal', 'good')) : '-'],
                    ]}
                />
                <p className="mt-3 flex gap-2 rounded-xl bg-primary-soft p-3 text-xs text-navy">
                    <Eye size={16} className="shrink-0 text-primary" />
                    Visus & buta warna diperiksa di stasiun Poli Mata, hasilnya masuk otomatis ke resume.
                </p>
            </div>
        </div>
    );
}

function AnamnesisStep({ form, visit, options }: { form: FormHelper; visit: Visit; options: NonNullable<ExaminationProps['options']> }) {
    const choice = (name: 'ppe_usage' | 'work_accident' | 'smoking' | 'alcohol', values: string[]) => (
        <Segmented value={form.data[name]} options={values.map((value) => ({ value, label: value }))} onChange={(value) => form.setData(name, value)} size="sm" />
    );

    return (
        <div className="space-y-5">
            <AutoBox
                rows={[
                    ['Perusahaan', visit.patient.companyName ?? 'Umum'],
                    ['Jabatan · area kerja', `${visit.patient.jobPosition ?? '-'} · ${workAreaLabel(visit.patient.workArea)}`],
                    ['Jenis MCU', visit.mcuTypeLabel ?? '-'],
                ]}
            />

            <FormField id="exposures" label="Paparan di tempat kerja (dipilih otomatis dari jabatan & area)" error={form.errors.exposures}>
                <PillToggleList options={options.exposures} selected={form.data.exposures} onChange={(values) => form.setData('exposures', values)} />
            </FormField>

            <div className="grid gap-5 sm:grid-cols-2">
                <FormField id="ppe_usage" label="Penggunaan APD">
                    {choice('ppe_usage', ['Selalu', 'Kadang', 'Tidak'])}
                </FormField>
                <FormField id="work_accident" label="Riwayat kecelakaan kerja">
                    {choice('work_accident', ['Tidak', 'Ya'])}
                </FormField>
                <FormField id="smoking" label="Merokok">
                    {choice('smoking', ['Tidak', 'Ya', 'Berhenti'])}
                </FormField>
                <FormField id="alcohol" label="Alkohol">
                    {choice('alcohol', ['Tidak', 'Ya'])}
                </FormField>
            </div>

            <FormField id="medical_history" label="Riwayat penyakit (pilih bila ada)" error={form.errors.medical_history}>
                <PillToggleList options={options.medicalHistory} selected={form.data.medical_history} onChange={(values) => form.setData('medical_history', values)} />
            </FormField>

            <FormField id="complaint" label="Keluhan saat ini" error={form.errors.complaint}>
                <input id="complaint" value={form.data.complaint} onChange={(event) => form.setData('complaint', event.target.value)} placeholder="Kosongkan bila tidak ada keluhan" className={inputClass(form.errors.complaint)} />
            </FormField>
        </div>
    );
}

function PhysicalStep({ form, systems }: { form: FormHelper; systems: string[] }) {
    const findings = form.data.physical_findings;
    const abnormalCount = Object.keys(findings).length;

    function setAbnormal(system: string, isAbnormal: boolean) {
        const next = { ...findings };
        if (isAbnormal) next[system] = next[system] ?? '';
        else delete next[system];
        form.setData('physical_findings', next);
    }

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-3">
                <p className="flex-1 text-sm text-slate-500">
                    Semua sistem tercatat <b>Normal</b>. Klik <b>Abnormal</b> hanya pada yang ada temuan.
                </p>
                <button type="button" onClick={() => form.setData('physical_findings', {})} className={buttonClass.secondary}>
                    <CheckCircle2 size={15} />
                    Semua normal
                </button>
            </div>

            <ul className="divide-y divide-slate-100 rounded-xl border border-line">
                {systems.map((system) => {
                    const isAbnormal = system in findings;

                    return (
                        <li key={system} className={cn('flex flex-wrap items-center gap-3 px-4 py-3', isAbnormal && 'bg-amber-50/50')}>
                            <span className="min-w-48 flex-1 text-sm font-medium text-navy">{system}</span>
                            <Segmented
                                value={isAbnormal ? 'ABNORMAL' : 'NORMAL'}
                                size="sm"
                                options={[
                                    { value: 'NORMAL', label: 'Normal' },
                                    { value: 'ABNORMAL', label: 'Abnormal' },
                                ]}
                                onChange={(value) => setAbnormal(system, value === 'ABNORMAL')}
                            />
                            {isAbnormal && (
                                <input
                                    autoFocus
                                    value={findings[system]}
                                    onChange={(event) => form.setData('physical_findings', { ...findings, [system]: event.target.value })}
                                    placeholder="Tuliskan temuan…"
                                    className={inputClass(undefined, 'basis-full')}
                                />
                            )}
                        </li>
                    );
                })}
            </ul>

            <p className={cn('rounded-xl p-3 text-sm', abnormalCount ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-800')}>
                {abnormalCount ? `${abnormalCount} temuan akan ikut ke resume & usulan Fit to Work.` : 'Tidak ada temuan — hasil fisik: dalam batas normal.'}
            </p>
        </div>
    );
}
