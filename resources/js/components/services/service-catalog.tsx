import type { ReactNode } from 'react';

import BackLink from '@/components/back-link';
import ServiceCategoryCard from '@/components/services/service-category-card';
import type { ServiceCategory } from '@/types';

type ServiceCatalogProps = {
    title: string;
    description: string;
    categories: ServiceCategory[];
    listLabel: string;
    footnote: string;
    /** Konten tambahan di bawah daftar kategori (mis. paket MCU). */
    children?: ReactNode;
};

/** Isi halaman informasi layanan (MCU & Layanan Umum). */
export default function ServiceCatalog({
    title,
    description,
    categories,
    listLabel,
    footnote,
    children,
}: ServiceCatalogProps) {
    return (
        <section className="mx-auto max-w-7xl px-5 py-10 sm:py-14 lg:px-8">
            <BackLink href="/">Kembali ke Beranda</BackLink>

            <div className="mt-8 max-w-3xl">
                <p className="text-sm font-semibold tracking-wide text-[#36A9A5]">KLINIK KLINIKA MEDIKA UTAMA</p>

                <h1 className="mt-3 text-3xl font-bold tracking-tight text-navy sm:text-4xl">{title}</h1>

                <p className="mt-4 text-sm leading-7 text-slate-600 sm:text-base">{description}</p>
            </div>

            <div className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                {categories.map((category) => (
                    <ServiceCategoryCard key={category.title} category={category} listLabel={listLabel} />
                ))}
            </div>

            {children}

            <div className="mt-10 border-t border-line-soft pt-6">
                <p className="text-center text-xs leading-6 text-slate-500">{footnote}</p>
            </div>
        </section>
    );
}
