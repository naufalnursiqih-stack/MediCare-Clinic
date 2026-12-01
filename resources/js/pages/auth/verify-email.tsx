import { Head, Link } from '@inertiajs/react';
import { CheckCircle2, XCircle } from 'lucide-react';

import PatientLayout from '@/layouts/patient-layout';
import { cn } from '@/lib/utils';

type VerifyEmailProps = {
    success: boolean;
    message: string;
    email: string;
};

/** Hasil verifikasi email pasien (GET /api/v1/auth/patient/verify-email). */
export default function VerifyEmail({ success, message, email }: VerifyEmailProps) {
    const Icon = success ? CheckCircle2 : XCircle;

    return (
        <PatientLayout className="flex items-start justify-center bg-surface px-5 pt-12 pb-8 sm:pt-16">
            <Head title="Verifikasi Email" />

            <div className="w-full max-w-lg rounded-2xl border border-line bg-white p-6 text-center shadow-sm sm:p-8">
                <div
                    className={cn(
                        'mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full',
                        success ? 'bg-accent-soft text-accent-dark' : 'bg-red-50 text-red-600',
                    )}
                >
                    <Icon size={34} />
                </div>

                <h1 className="text-2xl font-bold text-navy">
                    {success ? 'Email Terverifikasi' : 'Verifikasi Gagal'}
                </h1>
                <p className="mt-3 text-sm leading-6 text-slate-600">{message}</p>
                {email && <p className="mt-1 text-xs text-slate-400">{email}</p>}

                <Link
                    href={success ? '/login' : '/register'}
                    className="mt-6 inline-flex items-center justify-center rounded-xl bg-primary px-6 py-3 text-sm font-semibold text-white transition hover:bg-navy"
                >
                    {success ? 'Masuk ke Akun' : 'Kembali ke Registrasi'}
                </Link>
            </div>
        </PatientLayout>
    );
}
