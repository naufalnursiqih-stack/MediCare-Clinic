import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

type FormSectionProps = {
    icon: LucideIcon;
    title: string;
    description: string;
    children: ReactNode;
};

/** Kartu satu bagian formulir, lengkap dengan ikon dan judul. */
export default function FormSection({ icon: Icon, title, description, children }: FormSectionProps) {
    return (
        <section className="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-8">
            <div className="mb-6 flex items-center gap-3 border-b border-[#EAF0F5] pb-5">
                <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-primary">
                    <Icon size={23} />
                </div>

                <div>
                    <h2 className="font-bold text-navy">{title}</h2>
                    <p className="mt-1 text-xs text-slate-500">{description}</p>
                </div>
            </div>

            <div className="space-y-5">{children}</div>
        </section>
    );
}
