import type { ReactNode } from 'react';

import { AutoBox, RequirementTag } from '@/components/cms/clinic-ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import { bloodPressureCategory, bmiCategory, waistLimit } from '@/lib/clinic';
import { cn } from '@/lib/utils';
import type { Measurements } from '@/types/clinic';

type Tone = 'good' | 'warn' | 'crit';

const toneClass: Record<Tone, string> = {
    good: 'bg-emerald-50 text-emerald-700',
    warn: 'bg-amber-50 text-amber-700',
    crit: 'bg-red-50 text-red-700',
};

const badge = (label: string, tone: Tone) => <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', toneClass[tone])}>{label}</span>;

const fields: { name: keyof Measurements; label: string; unit: string; optional: boolean }[] = [
    { name: 'height_cm', label: 'Tinggi badan', unit: 'cm', optional: false },
    { name: 'weight_kg', label: 'Berat badan', unit: 'kg', optional: false },
    { name: 'waist_cm', label: 'Lingkar perut', unit: 'cm', optional: true },
    { name: 'systolic', label: 'Sistolik', unit: 'mmHg', optional: false },
    { name: 'diastolic', label: 'Diastolik', unit: 'mmHg', optional: false },
    { name: 'pulse', label: 'Nadi', unit: 'x/mnt', optional: true },
    { name: 'respiration', label: 'Napas', unit: 'x/mnt', optional: true },
    { name: 'temperature', label: 'Suhu', unit: '°C', optional: true },
];

/** Hasil hitung otomatis dari antropometri: IMT, lingkar perut, tekanan darah, nadi. */
function interpretationRows(data: Measurements, gender: string | null): [string, ReactNode][] {
    const height = Number(data.height_cm);
    const weight = Number(data.weight_kg);
    const waist = Number(data.waist_cm);
    const systolic = Number(data.systolic);
    const diastolic = Number(data.diastolic);
    const pulse = Number(data.pulse);
    const bmi = height && weight ? weight / (height / 100) ** 2 : null;

    return [
        ['IMT', bmi ? <span key="bmi">{bmi.toFixed(1).replace('.', ',')} {badge(bmiCategory(bmi).label, bmiCategory(bmi).tone)}</span> : 'isi TB & BB'],
        ['Lingkar perut', waist ? (waist >= waistLimit(gender) ? badge(`Obesitas sentral (≥ ${waistLimit(gender)})`, 'warn') : badge('Normal', 'good')) : '-'],
        [
            'Tekanan darah',
            systolic && diastolic ? (
                <span key="td">
                    {systolic}/{diastolic} {badge(bloodPressureCategory(systolic, diastolic).label, bloodPressureCategory(systolic, diastolic).tone)}
                </span>
            ) : (
                'isi sistolik & diastolik'
            ),
        ],
        ['Nadi', pulse ? (pulse > 100 ? badge('Takikardi', 'warn') : pulse < 60 ? badge('Bradikardi', 'warn') : badge('Normal', 'good')) : '-'],
    ];
}

type AnthropometryFieldsProps = {
    data: Measurements;
    errors: Partial<Record<keyof Measurements, string>>;
    onChange: (field: keyof Measurements, value: string) => void;
    gender: string | null;
    heightFromPrevious?: boolean;
};

/** Isian antropometri & tanda vital di registrasi Front Office. */
export function AnthropometryFields({ data, errors, onChange, gender, heightFromPrevious = false }: AnthropometryFieldsProps) {
    return (
        <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
                {fields.map(({ name, label, unit, optional }) => (
                    <FormField
                        key={name}
                        id={name}
                        label={
                            <>
                                {label}
                                <RequirementTag optional={optional} />
                            </>
                        }
                        error={errors[name]}
                    >
                        <div className="relative">
                            <input
                                id={name}
                                type="number"
                                step="any"
                                inputMode="decimal"
                                value={data[name] ?? ''}
                                onChange={(event) => onChange(name, event.target.value)}
                                className={inputClass(errors[name], 'pr-14 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none')}
                            />
                            <span className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-slate-400">{unit}</span>
                        </div>
                        {name === 'height_cm' && heightFromPrevious && <p className="text-xs text-accent-dark">dari MCU sebelumnya</p>}
                    </FormField>
                ))}
            </div>

            <AutoBox rows={interpretationRows(data, gender)} />
        </div>
    );
}

/** Ringkasan antropometri (baca saja) untuk dokter Poli MCU dan halaman antrean pasien. */
export function AnthropometrySummary({
    data,
    gender,
    measuredBy,
    emptyMessage = 'Antropometri belum diukur. Minta Front Office mengisinya dari menu Antrean.',
}: {
    data: Measurements | null;
    gender: string | null;
    measuredBy?: string | null;
    emptyMessage?: string;
}) {
    if (!data || !data.height_cm || !data.weight_kg || !data.systolic) {
        return <p className="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">{emptyMessage}</p>;
    }

    const value = (field: keyof Measurements, unit: string) => (data[field] ? `${String(data[field]).replace('.', ',')} ${unit}` : '-');

    return (
        <div className="space-y-3">
            <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                {fields.map(({ name, label, unit }) => (
                    <div key={name} className="flex justify-between gap-2 border-b border-dashed border-line py-1">
                        <dt className="text-slate-500">{label}</dt>
                        <dd className="font-semibold text-navy">{value(name, unit)}</dd>
                    </div>
                ))}
            </dl>
            <AutoBox rows={interpretationRows(data, gender).filter(([label]) => label !== 'Nadi')} />
            {measuredBy && <p className="text-xs text-slate-400">Diukur oleh {measuredBy} (Front Office)</p>}
        </div>
    );
}
