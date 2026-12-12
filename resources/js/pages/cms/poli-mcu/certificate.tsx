import { Link, router } from '@inertiajs/react';
import { Building2, FileText, Printer } from 'lucide-react';

import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { genderLabel, workAreaLabel } from '@/lib/clinic';
import { cn, formatDateTime, formatLongDate } from '@/lib/utils';
import type { FitStatus, PendingFollowUp, Visit } from '@/types/clinic';

type CertificateProps = {
    visit: Visit;
    certificate: {
        number: string;
        decision: FitStatus;
        decisionLabel: string;
        restrictions: string[];
        notes: string | null;
        followUpPoli: string | null;
        followUpDate: string | null;
        /** Tanggal pemeriksaan. Klinik tidak menetapkan masa berlaku; tindak lanjut menjadi kewenangan perusahaan. */
        examinedAt: string;
        decidedBy: string | null;
        decidedAt: string;
        /** 0 = sertifikat awal; 1, 2, ... = revisi (nomor bersufiks -R1, -R2). */
        revision: number;
        handedOverAt: string | null;
        handedOverBy: string | null;
    };
    pendingFollowUps: PendingFollowUp[];
    /** Sertifikat lama yang diganti revisi (DICABUT). */
    histories: CertificateHistoryRow[];
    reviewReason: string | null;
};

type CertificateHistoryRow = {
    id: number;
    number: string;
    decisionLabel: string;
    decidedBy: string | null;
    decidedAt: string | null;
    handedOverAt: string | null;
    revokedAt: string;
    revokedBy: string | null;
    revokeReason: string | null;
};

const decisionColor: Record<FitStatus, string> = {
    FIT: 'border-emerald-700 text-emerald-700',
    FIT_WITH_NOTE: 'border-amber-700 text-amber-700',
    TEMPORARY_UNFIT: 'border-orange-700 text-orange-700',
    UNFIT: 'border-red-700 text-red-700',
};

/** Sertifikat Medical Check-Up (Fit to Work) siap cetak. */
export default function Certificate({ visit, certificate, pendingFollowUps, histories, reviewReason }: CertificateProps) {
    const isDraft = pendingFollowUps.length > 0;
    const identity: [string, string][] = [
        ['Nama', visit.patient.name ?? '-'],
        ['NIK', visit.patient.nik ?? '-'],
        ['Tanggal lahir / umur', `${visit.patient.birthDate ? formatLongDate(visit.patient.birthDate) : '-'} / ${visit.patient.age ?? '-'} tahun`],
        ['Jenis kelamin', genderLabel(visit.patient.gender)],
        ['Perusahaan', visit.patient.companyName ?? '-'],
        ['Jabatan / area', `${visit.patient.jobPosition ?? '-'} / ${workAreaLabel(visit.patient.workArea)}`],
        ['Jenis MCU', `${visit.mcuTypeLabel ?? '-'} · ${visit.packageName ?? '-'}`],
        ['Tanggal pemeriksaan', formatLongDate(visit.visitDate)],
    ];

    return (
        <CmsLayout
            title="Sertifikat MCU"
            actions={
                <>
                    <Link href="/cms/poli-mcu/resume" className={buttonClass.secondary}>
                        Kembali
                    </Link>
                    {!certificate.handedOverAt && !isDraft && (
                        <button
                            type="button"
                            onClick={() => window.confirm('Tandai sertifikat ini sudah diserahkan ke perusahaan?') && router.post(`/cms/poli-mcu/sertifikat/${visit.id}/diserahkan`, {}, { preserveScroll: true })}
                            className={buttonClass.secondary}
                        >
                            <Building2 size={16} />
                            Sudah diserahkan ke perusahaan
                        </button>
                    )}
                    <a href={`/cms/poli-mcu/laporan/${visit.id}`} target="_blank" rel="noreferrer" className={buttonClass.secondary}>
                        <FileText size={16} />
                        Laporan MCU lengkap
                    </a>
                    <button type="button" onClick={() => window.print()} className={buttonClass.primary}>
                        <Printer size={16} />
                        Cetak sertifikat
                    </button>
                </>
            }
        >
            <div className="mx-auto mb-4 max-w-[210mm] space-y-2 text-sm print:hidden">
                {certificate.handedOverAt && (
                    <p className="rounded-xl bg-emerald-50 px-4 py-2 text-emerald-800">
                        Sudah diserahkan ke perusahaan · {formatDateTime(certificate.handedOverAt)} oleh {certificate.handedOverBy ?? '-'}
                    </p>
                )}
                {reviewReason && (
                    <p className="rounded-xl bg-amber-50 px-4 py-2 text-amber-800">
                        Perlu ditinjau ulang: {reviewReason}.{' '}
                        <Link href={`/cms/poli-mcu/resume/${visit.id}`} className="font-semibold underline">
                            Tinjau di Resume
                        </Link>
                    </p>
                )}
            </div>

            <article className="relative mx-auto max-w-[210mm] overflow-hidden bg-white p-8 text-sm text-slate-800 shadow-md sm:p-12 print:max-w-none print:p-0 print:shadow-none">
                {isDraft && (
                    <div aria-hidden className="pointer-events-none absolute inset-0 flex items-center justify-center">
                        <span className="-rotate-30 text-[120px] font-black tracking-widest text-red-500/15">DRAF</span>
                    </div>
                )}
                <header className="flex items-center gap-4 border-b-4 border-double border-slate-800 pb-4">
                    <img src="/images/logo-klinika-medika-utama.png" alt="Klinik Klinika Medika Utama" className="h-14 w-auto" />
                    <div>
                        <p className="font-bold text-navy">KLINIK KLINIKA MEDIKA UTAMA</p>
                        <p className="text-xs text-slate-500">Layanan Medical Check Up & Kesehatan Kerja</p>
                    </div>
                </header>

                <h1 className="mt-6 text-center text-lg font-bold tracking-wide text-navy">SERTIFIKAT MEDICAL CHECK-UP</h1>
                <p className="text-center font-mono text-xs">{certificate.number}</p>
                {certificate.revision > 0 && histories[0] && (
                    <p className="text-center text-xs text-slate-500">
                        Revisi ke-{certificate.revision} · menggantikan {histories[0].number}
                    </p>
                )}
                {isDraft && (
                    <p className="mt-3 rounded border border-red-300 bg-red-50 px-3 py-2 text-center text-xs font-semibold text-red-700">
                        DRAF · menunggu hasil {pendingFollowUps.map((item) => `${item.station} (${item.plan === 'SUSULAN' ? 'susulan' : 'rujukan'})`).join(', ')}
                    </p>
                )}

                <table className="mt-6 w-full">
                    <tbody>
                        {identity.map(([label, value]) => (
                            <tr key={label}>
                                <td className="w-48 py-1 text-slate-500">{label}</td>
                                <td className="py-1 font-semibold">{value}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>

                <p className={cn('mx-auto my-6 w-fit rounded-xl border-4 px-8 py-3 text-2xl font-bold tracking-widest', decisionColor[certificate.decision])}>
                    {certificate.decisionLabel.toUpperCase()}
                </p>

                {certificate.restrictions.length > 0 && (
                    <div className="mb-3">
                        <p className="font-bold">Restriksi kerja:</p>
                        <ul className="list-disc pl-6">
                            {certificate.restrictions.map((restriction) => (
                                <li key={restriction}>{restriction}</li>
                            ))}
                        </ul>
                    </div>
                )}

                {certificate.notes && (
                    <div className="mb-3">
                        <p className="font-bold">Catatan:</p>
                        <p className="whitespace-pre-line">{certificate.notes}</p>
                    </div>
                )}

                {certificate.followUpPoli && certificate.followUpDate && (
                    <p className="mb-3">
                        <b>Kontrol lanjutan:</b> {certificate.followUpPoli}, {formatLongDate(certificate.followUpDate)}
                    </p>
                )}

                <footer className="mt-10 flex items-end justify-between">
                    <p className="text-xs text-slate-500">Tanggal pemeriksaan {formatLongDate(certificate.examinedAt)}</p>
                    <div className="text-center text-xs">
                        <p>Dokter Pemeriksa,</p>
                        <div className="h-16" />
                        <p className="font-bold text-navy">{certificate.decidedBy ?? '-'}</p>
                        <p className="text-slate-500">Dokter Okupasi</p>
                    </div>
                </footer>
            </article>

            {histories.length > 0 && (
                <section className="mx-auto mt-6 max-w-[210mm] rounded-2xl border border-line bg-white p-5 text-sm print:hidden">
                    <h2 className="mb-3 font-bold text-navy">Sertifikat sebelumnya</h2>
                    <ul className="space-y-3">
                        {histories.map((history) => (
                            <li key={history.id} className="flex flex-wrap items-start gap-3 border-l-2 border-red-300 pl-3">
                                <span className="rounded bg-red-100 px-2 py-0.5 text-xs font-bold text-red-700">DICABUT</span>
                                <div className="min-w-0 flex-1">
                                    <p className="font-mono font-semibold">
                                        {history.number} · {history.decisionLabel}
                                    </p>
                                    <p className="text-xs text-slate-500">
                                        Dicabut {formatDateTime(history.revokedAt)} oleh {history.revokedBy ?? '-'} · Alasan: {history.revokeReason ?? '-'}
                                        {history.handedOverAt && ' · Sudah diserahkan ke perusahaan; kirimkan revisi.'}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </CmsLayout>
    );
}
