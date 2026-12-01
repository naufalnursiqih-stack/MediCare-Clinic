import { Link, usePage } from '@inertiajs/react';
import { LogOut, UserRound } from 'lucide-react';

/** Header bersama Portal Pasien: logo MEIDAC + menu akun pasien. */
export default function PatientHeader() {
    const { auth } = usePage().props;
    const patient = auth.patient;

    return (
        <header className="sticky top-0 z-50 border-b border-line-soft bg-white/95 backdrop-blur-xl">
            <div className="mx-auto flex h-20 max-w-7xl items-center justify-between gap-4 px-5 sm:px-8 lg:px-12">
                <Link href="/" className="flex shrink-0 items-center" aria-label="MEIDAC Patient Portal">
                    <img
                        src="/images/meidac-logo.png"
                        alt="MEIDAC Logo"
                        width={180}
                        height={72}
                        className="h-16 w-auto object-contain"
                    />
                </Link>

                {patient && (
                    <nav className="flex items-center gap-2 text-sm">
                        <Link
                            href="/profil"
                            className="inline-flex items-center gap-2 rounded-xl px-3 py-2 font-semibold text-navy transition hover:bg-primary-soft"
                        >
                            <UserRound size={18} />
                            <span className="hidden max-w-40 truncate sm:inline">{patient.fullName ?? 'Profil'}</span>
                        </Link>

                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            className="inline-flex items-center gap-2 rounded-xl px-3 py-2 text-slate-500 transition hover:bg-red-50 hover:text-red-600"
                        >
                            <LogOut size={18} />
                            <span className="hidden sm:inline">Keluar</span>
                        </Link>
                    </nav>
                )}
            </div>
        </header>
    );
}
