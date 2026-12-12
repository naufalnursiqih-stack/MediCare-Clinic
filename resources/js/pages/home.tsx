import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, ClipboardCheck, HeartPulse, Hospital, type LucideIcon } from 'lucide-react';

import PatientLayout from '@/layouts/patient-layout';
import { cn } from '@/lib/utils';

type ServiceLink = {
    href: string;
    title: string;
    description: string;
    icon: LucideIcon;
    iconClass: string;
};

const serviceLinks: ServiceLink[] = [
    {
        href: '/mcu',
        title: 'Medical Check Up',
        description: 'Pemeriksaan kesehatan untuk kebutuhan individu maupun perusahaan.',
        icon: ClipboardCheck,
        iconClass: 'bg-primary-soft text-primary',
    },
    {
        href: '/layanan-umum',
        title: 'Layanan Umum',
        description: 'Konsultasi dan pemeriksaan kesehatan umum.',
        icon: Hospital,
        iconClass: 'bg-accent-soft text-accent-dark',
    },
];

export default function Home() {
    return (
        <PatientLayout className="bg-surface">
            <Head title="Portal Pasien" />

            <section className="relative overflow-hidden">
                {/* Dekorasi latar */}
                <div className="absolute -top-32 -right-32 h-96 w-96 rounded-full bg-primary/10 blur-3xl" />
                <div className="absolute -bottom-40 -left-20 h-80 w-80 rounded-full bg-accent/10 blur-3xl" />

                <div className="relative mx-auto grid max-w-7xl items-center gap-10 px-5 py-12 sm:py-16 lg:grid-cols-2 lg:gap-12 lg:px-8 lg:py-24">
                    <Welcome />
                    <ServiceInfo />
                </div>
            </section>
        </PatientLayout>
    );
}

/** Kolom kiri: sambutan dan tombol daftar/masuk (atau kunjungan bila sudah login). */
function Welcome() {
    const { auth } = usePage().props;
    const isLoggedIn = !!auth.patient;

    return (
        <div>
            <div className="inline-flex items-center gap-2 rounded-full border border-line-soft bg-white px-4 py-2">
                <span className="h-2 w-2 rounded-full bg-accent" />
                <span className="text-xs font-semibold text-primary">Klinik Klinika Medika Utama</span>
            </div>

            <h2 className="mt-7 text-3xl leading-tight font-bold tracking-tight text-navy sm:text-4xl lg:text-5xl">
                Selamat Datang
                <span className="mt-2 block text-primary">di Portal Pasien MEIDAC</span>
            </h2>

            <p className="mt-6 max-w-lg text-sm leading-7 text-slate-600 sm:text-base">
                Portal ini merupakan sarana digital untuk mengakses layanan administrasi dan pendaftaran pasien Klinik
                Klinika Medika Utama.
            </p>

            <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                <Link
                    href={isLoggedIn ? '/tujuan' : '/register'}
                    className="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-6 py-3.5 text-sm font-semibold text-white shadow-sm transition hover:bg-navy"
                >
                    {isLoggedIn ? 'Buat Kunjungan' : 'Daftar Pasien'}
                    <ArrowRight size={18} />
                </Link>

                <Link
                    href={isLoggedIn ? '/profil' : '/login'}
                    className="inline-flex items-center justify-center rounded-xl border border-[#C9D9E8] bg-white px-6 py-3.5 text-sm font-semibold text-navy transition hover:border-primary hover:text-primary"
                >
                    {isLoggedIn ? 'Profil Saya' : 'Masuk'}
                </Link>
            </div>

            <div className="mt-6 flex items-center gap-2 text-xs text-slate-500">
                <CheckCircle2 size={16} className="text-accent" />
                Portal resmi Klinik Klinika Medika Utama.
                <span className="text-slate-300">·</span>
                <Link href="/cms/login" className="font-semibold text-primary hover:underline">
                    Masuk Petugas
                </Link>
            </div>
        </div>
    );
}

/** Kolom kanan: kartu jenis layanan. */
function ServiceInfo() {
    return (
        <div className="rounded-3xl border border-line bg-white p-5 shadow-xl shadow-navy/5 sm:p-8">
            <div className="flex items-center justify-between gap-3">
                <div>
                    <p className="text-sm font-medium text-slate-500">Informasi Layanan</p>
                    <h3 className="mt-1 text-xl font-bold text-navy">Jenis Layanan</h3>
                </div>

                <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-primary-soft text-primary">
                    <HeartPulse size={27} />
                </div>
            </div>

            <div className="mt-6 grid gap-4 sm:grid-cols-2">
                {serviceLinks.map(({ href, title, description, icon: Icon, iconClass }) => (
                    <Link
                        key={href}
                        href={href}
                        className="block rounded-2xl border border-line p-5 transition hover:border-primary hover:shadow-md"
                    >
                        <div className={cn('flex h-11 w-11 items-center justify-center rounded-xl', iconClass)}>
                            <Icon size={23} />
                        </div>
                        <h4 className="mt-4 font-semibold text-navy">{title}</h4>
                        <p className="mt-2 text-xs leading-6 text-slate-500">{description}</p>
                    </Link>
                ))}
            </div>

            <div className="mt-5 flex items-start gap-3 rounded-xl bg-primary-soft p-4">
                <CheckCircle2 size={20} className="mt-0.5 shrink-0 text-accent-dark" />
                <div>
                    <p className="text-sm font-semibold text-navy">Informasi Pendaftaran</p>
                    <p className="mt-1 text-xs leading-5 text-slate-600">
                        Pasien dapat mengisi informasi awal dan melengkapi persetujuan sebelum proses registrasi di
                        klinik.
                    </p>
                </div>
            </div>
        </div>
    );
}
