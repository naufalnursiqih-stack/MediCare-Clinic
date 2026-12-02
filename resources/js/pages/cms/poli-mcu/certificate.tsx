import { Link } from '@inertiajs/react';
import { Printer } from 'lucide-react';

import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { genderLabel, workAreaLabel } from '@/lib/clinic';
import { cn, formatLongDate } from '@/lib/utils';
import type { FitStatus, Visit } from '@/types/clinic';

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
        validUntil: string;
        decidedBy: string | null;
        decidedAt: string;
    };
};

const decisionColor: Record<FitStatus, string> = {
    FIT: 'border-emerald-700 text-emerald-700',
    FIT_WITH_NOTE: 'border-amber-700 text-amber-700',
    TEMPORARY_UNFIT: 'border-orange-700 text-orange-700',
    UNFIT: 'border-red-700 text-red-700',
};

/** Sertifikat Medical Check-Up (Fit to Work) siap cetak. */
export default function Certificate({ visit, certificate }: CertificateProps) {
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
                    <button type="button" onClick={() => window.print()} className={buttonClass.primary}>
                        <Printer size={16} />
                        Cetak / PDF
                    </button>
                </>
            }
        >
            <article className="mx-auto max-w-[210mm] bg-white p-8 text-sm text-slate-800 shadow-md sm:p-12 print:max-w-none print:p-0 print:shadow-none">
                <header className="flex items-center gap-4 border-b-4 border-double border-slate-800 pb-4">
                    <img src="/images/logo-klinik-sagraha.png" alt="Klinik Sagraha Husada" className="h-14 w-auto" />
                    <div>
                        <p className="font-bold text-navy">KLINIK SAGRAHA HUSADA</p>
                        <p className="text-xs text-slate-500">Layanan Medical Check Up & Kesehatan Kerja</p>
                    </div>
                </header>

                <h1 className="mt-6 text-center text-lg font-bold tracking-wide text-navy">SERTIFIKAT MEDICAL CHECK-UP</h1>
                <p className="text-center font-mono text-xs">{certificate.number}</p>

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
                    <p className="text-xs text-slate-500">Berlaku sampai {formatLongDate(certificate.validUntil)}</p>
                    <div className="text-center text-xs">
                        <p>Dokter Pemeriksa,</p>
                        <div className="h-16" />
                        <p className="font-bold text-navy">{certificate.decidedBy ?? '-'}</p>
                        <p className="text-slate-500">Dokter Okupasi</p>
                    </div>
                </footer>
            </article>
        </CmsLayout>
    );
}
