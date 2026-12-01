import { cn } from '@/lib/utils';
import type { ServiceCategory } from '@/types';

const iconColors = {
    blue: 'bg-primary-soft text-primary',
    turquoise: 'bg-accent-soft text-accent-dark',
} as const;

type ServiceCategoryCardProps = {
    category: ServiceCategory;
    /** Judul daftar layanan, contoh: "Cakupan Layanan". */
    listLabel: string;
};

/** Kartu satu kategori layanan beserta daftar cakupannya. */
export default function ServiceCategoryCard({ category, listLabel }: ServiceCategoryCardProps) {
    const Icon = category.icon;

    return (
        <article className="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
            <div className={cn('flex h-12 w-12 items-center justify-center rounded-xl', iconColors[category.color])}>
                <Icon size={25} />
            </div>

            <h2 className="mt-5 text-lg leading-snug font-bold text-navy">{category.title}</h2>

            <p className="mt-2 text-sm leading-6 text-slate-500">{category.description}</p>

            {category.availability && (
                <p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs leading-5 text-amber-800">
                    {category.availability}
                </p>
            )}

            <div className="mt-5 border-t border-[#EAF0F5] pt-4">
                <p className="text-xs font-semibold tracking-wide text-slate-400 uppercase">{listLabel}</p>

                <ul className="mt-3 space-y-2">
                    {category.services.map((service) => (
                        <li key={service} className="flex items-start gap-2 text-sm leading-5 text-slate-600">
                            <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-accent" />
                            {service}
                        </li>
                    ))}
                </ul>
            </div>
        </article>
    );
}
