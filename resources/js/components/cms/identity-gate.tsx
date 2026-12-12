import { Camera, ShieldCheck } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { QueueNumber } from '@/components/cms/clinic-ui';
import { genderLabel } from '@/lib/clinic';
import { buttonClass } from '@/lib/cms';
import { formatLongDate } from '@/lib/utils';
import type { Visit, VisitPurpose } from '@/types/clinic';

export type PatientIdentity = {
    name: string | null;
    medicalRecordNumber: string | null;
    nik: string | null;
    birthDate: string | null;
    age: number | null;
    gender: string | null;
    companyName: string | null;
    queueNumber?: string | null;
    purpose?: VisitPurpose;
    photo?: string | null;
};

/** Identitas dari data kunjungan (Poli MCU, Front Office). */
export function visitIdentity(visit: Visit, photo?: string | null): PatientIdentity {
    return {
        name: visit.patient.name,
        medicalRecordNumber: visit.patient.medicalRecordNumber,
        nik: visit.patient.nik,
        birthDate: visit.patient.birthDate,
        age: visit.patient.age,
        gender: visit.patient.gender,
        companyName: visit.patient.companyName,
        queueNumber: visit.queueNumber,
        purpose: visit.purpose,
        photo,
    };
}

/** Konfirmasi identitas diingat per tab browser, agar tidak ditanya ulang saat halaman dimuat ulang. */
const STORAGE_PREFIX = 'meidac.identity-confirmed:';

function wasConfirmed(confirmKey: string): boolean {
    return typeof window !== 'undefined' && window.sessionStorage.getItem(STORAGE_PREFIX + confirmKey) === '1';
}

/**
 * Identitas pasien ditampilkan lebih dulu sebelum petugas memproses (keselamatan pasien:
 * pastikan pasien yang dilayani benar). Isi halaman baru tampil setelah petugas menekan
 * "Identitas sesuai". `enabled = false` (mis. hanya melihat hasil yang sudah selesai) melewati konfirmasi.
 */
export function IdentityGate({ identity, confirmKey, enabled = true, children }: { identity: PatientIdentity; confirmKey: string; enabled?: boolean; children: ReactNode }) {
    const [confirmed, setConfirmed] = useState(() => wasConfirmed(confirmKey));
    const [confirmedKey, setConfirmedKey] = useState(confirmKey);

    // Pasien berganti (mis. "Simpan & berikutnya") tanpa komponen dimuat ulang: tanya lagi.
    if (confirmedKey !== confirmKey) {
        setConfirmedKey(confirmKey);
        setConfirmed(wasConfirmed(confirmKey));
    }

    if (!enabled || confirmed) {
        return <>{children}</>;
    }

    function confirm() {
        window.sessionStorage.setItem(STORAGE_PREFIX + confirmKey, '1');
        setConfirmed(true);
    }

    const rows: [string, ReactNode][] = [
        ['No. RM', identity.medicalRecordNumber ?? '-'],
        ['NIK', identity.nik ?? '-'],
        ['Tanggal lahir', identity.birthDate ? `${formatLongDate(identity.birthDate)}${identity.age !== null ? ` (${identity.age} tahun)` : ''}` : identity.age !== null ? `${identity.age} tahun` : '-'],
        ['Jenis kelamin', genderLabel(identity.gender)],
        ['Perusahaan', identity.companyName ?? 'Umum'],
    ];

    return (
        <section className="mx-auto max-w-2xl rounded-2xl border border-primary/30 bg-white p-4 shadow-sm sm:p-6">
            <div className="mb-4 flex items-center gap-2 text-primary">
                <ShieldCheck size={20} />
                <p className="text-sm font-bold tracking-wide uppercase">Cocokkan identitas pasien</p>
            </div>

            <div className="flex flex-col gap-4 sm:flex-row">
                <div className="mx-auto flex h-40 w-32 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-line bg-surface sm:mx-0">
                    {identity.photo ? (
                        <img src={identity.photo} alt={`Foto ${identity.name ?? 'pasien'}`} className="h-full w-full object-cover" />
                    ) : (
                        <div className="flex flex-col items-center gap-1 px-2 text-center text-xs text-slate-400">
                            <Camera size={24} />
                            Belum ada foto
                        </div>
                    )}
                </div>

                <div className="min-w-0 flex-1">
                    <div className="flex items-start gap-3">
                        {identity.queueNumber !== undefined && <QueueNumber value={identity.queueNumber ?? null} purpose={identity.purpose} />}
                        <p className="text-xl leading-tight font-bold break-words text-navy">{identity.name ?? '-'}</p>
                    </div>
                    <dl className="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                        {rows.map(([label, value]) => (
                            <div key={label} className="contents">
                                <dt className="text-slate-500">{label}</dt>
                                <dd className="font-semibold break-words text-navy">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </div>
            </div>

            <p className="mt-4 rounded-xl bg-amber-50 px-3 py-2 text-xs leading-5 text-amber-800">
                Tanyakan nama lengkap dan tanggal lahir pasien, lalu cocokkan dengan data dan foto di atas sebelum melanjutkan.
            </p>

            <button type="button" onClick={confirm} className={`${buttonClass.primary} mt-4 w-full`}>
                <ShieldCheck size={16} />
                Identitas sesuai, lanjutkan
            </button>
        </section>
    );
}
