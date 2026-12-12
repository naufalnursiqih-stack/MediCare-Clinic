import { Check, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

import { fitColors, fitLabels, flagLabels, stationStatusLabels } from '@/lib/clinic';
import { cn } from '@/lib/utils';
import type { FitStatus, ResultFlag, VisitPurpose, VisitStation, VisitStatus } from '@/types/clinic';

/** Kartu angka ringkasan di beranda. */
export function StatCard({ icon: Icon, label, value, hint }: { icon: LucideIcon; label: string; value: ReactNode; hint?: ReactNode }) {
    return (
        <div className="min-w-0 rounded-xl border border-line bg-white p-3 shadow-sm sm:rounded-2xl sm:p-5">
            <div className="flex items-center gap-2 text-xs leading-tight text-slate-500 sm:text-sm">
                <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary sm:h-8 sm:w-8">
                    <Icon size={16} />
                </span>
                {label}
            </div>
            <p className="mt-2 text-lg font-bold tracking-tight break-words text-navy sm:mt-3 sm:text-3xl">{value}</p>
            {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
        </div>
    );
}

const queueColors: Record<VisitPurpose, string> = {
    MCU: 'bg-primary text-white',
    GENERAL: 'bg-accent-dark text-white',
    CONTROL: 'bg-amber-500 text-white',
};

/** Nomor antrean berwarna sesuai jenis kunjungan (M- MCU, U- Umum, K- Kontrol). */
export function QueueNumber({ value, purpose = 'MCU' }: { value: string | null; purpose?: VisitPurpose }) {
    return (
        <span className={cn('inline-flex min-w-16 justify-center rounded-lg px-2 py-1 font-mono text-xs font-bold', queueColors[purpose])}>
            {value ?? '—'}
        </span>
    );
}

const statusColors: Record<VisitStatus, string> = {
    WAITING_CONSENT: 'bg-slate-100 text-slate-600',
    CONSENT_QUESTION: 'bg-amber-50 text-amber-800',
    WAITING_REGISTRATION: 'bg-sky-50 text-sky-700',
    WAITING: 'bg-slate-100 text-slate-600',
    IN_PROGRESS: 'bg-amber-50 text-amber-700',
    DONE: 'bg-emerald-50 text-emerald-700',
    CANCELLED: 'bg-red-50 text-red-700',
    EXPIRED: 'bg-slate-100 text-slate-500',
};

export function VisitStatusBadge({ status, label }: { status: VisitStatus; label: string }) {
    return <span className={cn('inline-flex rounded-full px-2.5 py-1 text-xs font-semibold', statusColors[status])}>{label}</span>;
}

/** Hasil Fit to Work. */
export function FitBadge({ decision }: { decision: FitStatus | null | undefined }) {
    if (!decision) return <span className="text-xs text-slate-400">Belum ada</span>;

    return (
        <span className={cn('inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold', fitColors[decision])}>{fitLabels[decision]}</span>
    );
}

const flagColors: Record<ResultFlag, string> = {
    NORMAL: 'bg-emerald-50 text-emerald-700',
    ATTENTION: 'bg-amber-50 text-amber-700',
    CRITICAL: 'bg-red-50 text-red-700',
};

export function FlagBadge({ flag }: { flag: ResultFlag | null }) {
    if (!flag) return <span className="text-xs text-slate-400">Belum</span>;

    return <span className={cn('inline-flex rounded-full px-2.5 py-1 text-xs font-semibold', flagColors[flag])}>{flagLabels[flag]}</span>;
}

/** Deretan stasiun peserta: hijau selesai, kuning sedang diperiksa, abu-abu menunggu. */
export function StationChips({ stations }: { stations: VisitStation[] }) {
    return (
        <div className="flex flex-wrap gap-1">
            {stations.map((station) => (
                <span
                    key={station.id}
                    title={`${station.label} — ${stationStatusLabels[station.status]}`}
                    className={cn(
                        'inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-semibold',
                        station.status === 'DONE' && 'bg-emerald-50 text-emerald-700',
                        station.status === 'IN_PROGRESS' && 'bg-amber-100 text-amber-800',
                        station.status === 'AWAITING_READING' && 'bg-sky-100 text-sky-800',
                        station.status === 'WAITING' && 'bg-slate-100 text-slate-500',
                    )}
                >
                    {station.status === 'DONE' && <Check size={11} />}
                    {station.short}
                </span>
            ))}
        </div>
    );
}

export function ProgressBar({ value, className }: { value: number; className?: string }) {
    return (
        <div className={cn('h-1.5 overflow-hidden rounded-full bg-slate-100', className)}>
            <div className="h-full rounded-full bg-accent transition-all" style={{ width: `${Math.min(100, Math.max(0, value))}%` }} />
        </div>
    );
}

/** Kotak "dihitung otomatis" berisi pasangan label–nilai. */
export function AutoBox({ rows, className }: { rows: [string, ReactNode][]; className?: string }) {
    return (
        <dl className={cn('divide-y divide-line rounded-xl border border-line bg-surface text-sm', className)}>
            {rows.map(([label, value]) => (
                <div key={label} className="flex items-center justify-between gap-4 px-4 py-2.5">
                    <dt className="text-slate-500">{label}</dt>
                    <dd className="text-right font-semibold text-navy">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

/** Tombol pilihan tunggal berderet (segmented control). */
export function Segmented<T extends string>({ value, options, onChange, size = 'md' }: { value: T; options: { value: T; label: string }[]; onChange: (value: T) => void; size?: 'sm' | 'md' }) {
    return (
        <div className="inline-flex max-w-full overflow-x-auto rounded-xl border border-line bg-surface p-1 [scrollbar-width:none]">
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    onClick={() => onChange(option.value)}
                    className={cn(
                        'shrink-0 rounded-lg font-semibold whitespace-nowrap transition',
                        size === 'sm' ? 'px-2.5 py-1 text-xs' : 'px-3.5 py-1.5 text-sm',
                        value === option.value ? 'bg-white text-primary shadow-sm' : 'text-slate-500 hover:text-navy',
                    )}
                >
                    {option.label}
                </button>
            ))}
        </div>
    );
}

/** Daftar tombol pilihan ganda (pill). */
export function PillToggleList({ options, selected, onChange }: { options: string[]; selected: string[]; onChange: (values: string[]) => void }) {
    return (
        <div className="flex flex-wrap gap-2">
            {options.map((option) => {
                const isOn = selected.includes(option);

                return (
                    <button
                        key={option}
                        type="button"
                        onClick={() => onChange(isOn ? selected.filter((value) => value !== option) : [...selected, option])}
                        className={cn(
                            'rounded-full border px-3 py-1.5 text-sm font-medium transition',
                            isOn ? 'border-primary bg-primary-soft text-primary' : 'border-line bg-white text-slate-600 hover:border-primary/40',
                        )}
                    >
                        {option}
                    </button>
                );
            })}
        </div>
    );
}

/** Penanda isian wajib / opsional di samping label. */
export function RequirementTag({ optional }: { optional: boolean }) {
    return (
        <span
            className={cn(
                'ml-1.5 inline-flex rounded px-1.5 py-px align-middle text-[10px] font-semibold tracking-wide uppercase',
                optional ? 'bg-slate-100 text-slate-500' : 'bg-red-50 text-red-600',
            )}
        >
            {optional ? 'Opsional' : 'Wajib'}
        </span>
    );
}

export function EmptyState({ children }: { children: ReactNode }) {
    return <div className="rounded-xl border border-dashed border-line px-4 py-10 text-center text-sm text-slate-500">{children}</div>;
}
