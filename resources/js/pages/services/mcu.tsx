import { Head } from '@inertiajs/react';
import { Package } from 'lucide-react';

import ServiceCatalog from '@/components/services/service-catalog';
import { mcuServices } from '@/data/services';
import PatientLayout from '@/layouts/patient-layout';
import { formatCurrency } from '@/lib/utils';
import type { McuPackage } from '@/types/api';

type McuServicesProps = {
    /** Paket aktif dari GET /api/v1/public/mcu-packages; `null` bila backend gagal, `undefined` saat dimuat. */
    packages?: McuPackage[] | null;
};

export default function McuServices({ packages }: McuServicesProps) {
    return (
        <PatientLayout className="bg-surface">
            <Head title="Medical Check Up" />

            <ServiceCatalog
                title="Medical Check Up (MCU)"
                description="Klinik Klinika Medika Utama menyediakan layanan pemeriksaan kesehatan untuk membantu mengevaluasi kondisi kesehatan individu maupun pekerja. Pemeriksaan dapat mencakup berbagai metode diagnostik, pemeriksaan laboratorium, dan pemeriksaan fisik sesuai kebutuhan."
                categories={mcuServices}
                listLabel="Cakupan Pemeriksaan"
                footnote="Informasi layanan Medical Check Up Klinik Klinika Medika Utama. Jenis dan cakupan pemeriksaan dapat disesuaikan dengan paket MCU serta kebutuhan pemeriksaan."
            >
                <McuPackageList packages={packages} />
            </ServiceCatalog>
        </PatientLayout>
    );
}

function McuPackageList({ packages }: McuServicesProps) {
    if (packages === null) {
        return null;
    }

    return (
        <section className="mt-12">
            <p className="text-sm font-semibold tracking-wide text-[#36A9A5]">PAKET TERSEDIA</p>
            <h2 className="mt-2 text-2xl font-bold tracking-tight text-navy">Paket Medical Check Up</h2>

            <div className="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                {packages === undefined
                    ? [1, 2, 3].map((key) => (
                          <div key={key} className="h-40 animate-pulse rounded-2xl border border-line bg-white" />
                      ))
                    : packages.map((item) => (
                          <article key={item.id} className="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
                              <div className="flex items-start justify-between gap-3">
                                  <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-primary-soft text-primary">
                                      <Package size={22} />
                                  </div>
                                  <span className="rounded-full bg-accent-soft px-3 py-1 text-xs font-semibold text-accent-dark">
                                      {item.code}
                                  </span>
                              </div>
                              <h3 className="mt-4 text-lg leading-snug font-bold text-navy">{item.name}</h3>
                              {item.description && (
                                  <p className="mt-2 text-sm leading-6 text-slate-500">{item.description}</p>
                              )}
                              <div className="mt-4 flex items-end justify-between border-t border-[#EAF0F5] pt-4">
                                  <p className="text-lg font-bold text-primary">{formatCurrency(item.price)}</p>
                                  {item.examinationsCount != null && (
                                      <p className="text-xs text-slate-500">{item.examinationsCount} pemeriksaan</p>
                                  )}
                              </div>
                          </article>
                      ))}
            </div>

            {packages?.length === 0 && <p className="mt-4 text-sm text-slate-500">Belum ada paket MCU aktif.</p>}
        </section>
    );
}
