import { Head, Link } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';

import FlashMessage from '@/components/flash-message';

type ErrorPageProps = {
    status: number;
    message: string;
    area: 'patient' | 'cms';
};

const titles: Record<number, string> = {
    403: 'Akses Ditolak',
    404: 'Tidak Ditemukan',
    422: 'Permintaan Tidak Valid',
    502: 'Server Backend Bermasalah',
    503: 'Server Backend Tidak Tersedia',
};

/** Halaman error untuk kegagalan backend MEIDAC maupun 403/404 aplikasi ini. */
export default function ErrorPage({ status, message, area }: ErrorPageProps) {
    const homeUrl = area === 'cms' ? '/cms' : '/';

    return (
        <main className="flex min-h-screen items-center justify-center bg-surface px-5 py-10">
            <Head title={titles[status] ?? 'Terjadi Kesalahan'} />
            <FlashMessage />

            <div className="w-full max-w-lg rounded-2xl border border-line bg-white p-6 text-center shadow-sm sm:p-8">
                <div className="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                    <AlertTriangle size={28} />
                </div>

                <p className="text-xs font-semibold tracking-[0.2em] text-sky">KODE {status}</p>
                <h1 className="mt-2 text-2xl font-bold text-navy">{titles[status] ?? 'Terjadi Kesalahan'}</h1>
                <p className="mt-3 text-sm leading-6 text-slate-600">{message}</p>

                <div className="mt-6 flex flex-col justify-center gap-3 sm:flex-row">
                    <button
                        type="button"
                        onClick={() => window.history.back()}
                        className="rounded-xl border border-slate-200 px-5 py-3 text-sm font-semibold text-slate-600 transition hover:bg-slate-50"
                    >
                        Kembali
                    </button>
                    <Link
                        href={homeUrl}
                        className="rounded-xl bg-primary px-5 py-3 text-sm font-semibold text-white transition hover:bg-navy"
                    >
                        {area === 'cms' ? 'Ke Dashboard CMS' : 'Ke Beranda'}
                    </Link>
                </div>
            </div>
        </main>
    );
}
