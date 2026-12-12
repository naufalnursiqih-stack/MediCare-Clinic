import { Link } from '@inertiajs/react';
import { CheckCircle2, ChevronRight, Clock3, type LucideIcon } from 'lucide-react';

import { cn } from '@/lib/utils';

type ConsentChoiceCardProps = {
    name: string;
    number: string;
    title: string;
    description: string;
    icon: LucideIcon;
    /** Tautan baca dokumen; kosongkan bila isi dokumen ditampilkan di tempat lain (mis. layar FO). */
    documentUrl?: string;
    agreed: boolean;
    onChange: (agreed: boolean) => void;
};

/**
 * Kartu satu dokumen persetujuan. Semua dokumen wajib disetujui: pasien mencentang
 * "Saya telah membaca dan menyetujui" (tidak ada pilihan Tidak Setuju; bila belum setuju,
 * pasien memakai tombol "Saya belum setuju / ada pertanyaan").
 */
export default function ConsentChoiceCard({ name, number, title, description, icon: Icon, documentUrl, agreed, onChange }: ConsentChoiceCardProps) {
    return (
        <article className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div className="flex items-start gap-3">
                <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-royal">
                    <Icon size={21} />
                </div>

                <div className="min-w-0 flex-1">
                    <div className="mb-1 flex flex-wrap items-center gap-2">
                        <span className="text-[11px] font-bold text-sky">{number}</span>

                        {agreed ? (
                            <span className="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700">
                                <CheckCircle2 size={13} />
                                Disetujui
                            </span>
                        ) : (
                            <span className="inline-flex items-center gap-1 text-[11px] text-slate-400">
                                <Clock3 size={13} />
                                Belum disetujui
                            </span>
                        )}
                    </div>

                    <h3 className="text-base leading-6 font-bold text-ink">{title}</h3>
                    <p className="mt-1 text-sm leading-5 text-slate-500">{description}</p>

                    {documentUrl && (
                        <Link href={documentUrl} className="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-royal transition hover:text-ink">
                            Baca dokumen
                            <ChevronRight size={16} />
                        </Link>
                    )}
                </div>
            </div>

            <label
                className={cn(
                    'mt-4 flex cursor-pointer items-start gap-3 rounded-lg border px-3 py-3 text-sm transition',
                    agreed ? 'border-sky bg-blue-50 font-semibold text-ink' : 'border-slate-200 text-slate-600 hover:border-blue-300',
                )}
            >
                <input type="checkbox" name={name} checked={agreed} onChange={(event) => onChange(event.target.checked)} className="mt-0.5 h-4 w-4 shrink-0 accent-royal" />
                Saya telah membaca dan menyetujui dokumen ini
            </label>
        </article>
    );
}
