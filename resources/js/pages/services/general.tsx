import { Head } from '@inertiajs/react';

import ServiceCatalog from '@/components/services/service-catalog';
import { generalServices } from '@/data/services';
import PatientLayout from '@/layouts/patient-layout';

export default function GeneralServices() {
    return (
        <PatientLayout className="bg-surface">
            <Head title="Layanan Umum" />

            <ServiceCatalog
                title="Layanan Umum"
                description="Menyediakan berbagai layanan pemeriksaan kesehatan, konsultasi medis, dan pemeriksaan penunjang. Berikut merupakan informasi mengenai jenis layanan yang tersedia."
                categories={generalServices}
                listLabel="Cakupan Layanan"
                footnote="Informasi layanan Klinik Klinika Medika Utama. Ketersediaan pemeriksaan mengikuti fasilitas dan ketentuan operasional klinik."
            />
        </PatientLayout>
    );
}
