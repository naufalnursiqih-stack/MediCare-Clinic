import { Link } from '@inertiajs/react';
import { CheckCircle2, ChevronRight, Clock3, type LucideIcon } from 'lucide-react';

import { cn } from '@/lib/utils';
import type { ConsentDecision } from '@/types';

const OPTIONS: { label: string; value: ConsentDecision }[] = [
    { label: 'Setuju', value: 'AGREE' },
    { label: 'Tidak Setuju', value: 'DISAGREE' },
];

type ConsentChoiceCardProps = {
    name: string;
    number: string;
    title: string;
    description: string;
    icon: LucideIcon;
    documentUrl: string;
    decision: ConsentDecision | null;
    onChange: (decision: ConsentDecision) => void;
};

/** Kartu satu dokumen persetujuan dengan pilihan Setuju / Tidak Setuju. */
export default function ConsentChoiceCard({
    name,
    number,
    title,
    description,
    icon: Icon,
    documentUrl,
    decision,
    onChange,
}: ConsentChoiceCardProps) {
    return (
        <article className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div className="flex items-start gap-3">
                <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-royal">
                    <Icon size={21} />
                </div>

                <div className="min-w-0 flex-1">
                    <div className="mb-1 flex flex-wrap items-center gap-2">
                        <span className="text-[11px] font-bold text-sky">{number}</span>

                        {decision ? (
                            <span className="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700">
                                <CheckCircle2 size={13} />
                                Sudah dipilih
                            </span>
                        ) : (
                            <span className="inline-flex items-center gap-1 text-[11px] text-slate-400">
                                <Clock3 size={13} />
                                Belum dipilih
                            </span>
                        )}
                    </div>

                    <h3 className="text-base leading-6 font-bold text-ink">{title}</h3>
                    <p className="mt-1 text-sm leading-5 text-slate-500">{description}</p>

                    <Link
                        href={documentUrl}
                        className="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-royal transition hover:text-ink"
                    >
                        Baca dokumen
                        <ChevronRight size={16} />
                    </Link>
                </div>
            </div>

            <fieldset className="mt-4 border-t border-slate-100 pt-3">
                <legend className="mb-2 text-xs font-medium text-slate-500">Pilihan persetujuan</legend>

                <div className="flex flex-wrap gap-2">
                    {OPTIONS.map((option) => {
                        const isChecked = decision === option.value;

                        return (
                            <label
                                key={option.value}
                                className={cn(
                                    'inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2.5 text-sm transition',
                                    isChecked
                                        ? 'border-sky bg-blue-50 font-semibold text-ink'
                                        : 'border-slate-200 text-slate-600 hover:border-blue-300',
                                )}
                            >
                                <input
                                    type="radio"
                                    name={name}
                                    value={option.value}
                                    checked={isChecked}
                                    onChange={() => onChange(option.value)}
                                    className="h-4 w-4 accent-royal"
                                />
                                {option.label}
                            </label>
                        );
                    })}
                </div>
            </fieldset>
        </article>
    );
}
