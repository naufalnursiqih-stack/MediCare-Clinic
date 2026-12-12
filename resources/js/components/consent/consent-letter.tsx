import { formatLongDate } from '@/lib/utils';
import type { PatientData } from '@/types';

type ConsentLetterProps = {
    title: string;
    patient: PatientData;
    paragraphs: string[];
    signature?: string | null;
    dateLabel?: string;
    decisionLabel?: string;
};

/** Surat persetujuan berukuran A4 yang ditampilkan pada halaman preview. */
export default function ConsentLetter({
    title,
    patient,
    paragraphs,
    signature,
    dateLabel = '-',
    decisionLabel = 'SETUJU',
}: ConsentLetterProps) {
    const birthInfo = [patient.birthPlace, formatLongDate(patient.birthDate)].filter(Boolean).join(', ');

    const identityRows = [
        { label: 'Nama lengkap', value: patient.fullName, isBold: true },
        { label: 'NIK', value: patient.nik },
        { label: 'Tempat, tanggal lahir', value: birthInfo },
        { label: 'Jenis kelamin', value: patient.gender },
        { label: 'Alamat', value: patient.address },
        { label: 'Perusahaan', value: patient.companyName },
        { label: 'Posisi', value: patient.position },
    ];

    return (
        <article className="mx-auto w-full max-w-[210mm] overflow-hidden bg-white text-slate-800 shadow-md print:max-w-none print:shadow-none">
            <div className="min-h-[297mm] px-8 py-9 sm:px-12 sm:py-12 print:min-h-0 print:px-12 print:py-10">
                {/* Kop surat */}
                <header className="flex justify-end">
                    <img
                        src="/images/logo-klinika-medika-utama.png"
                        alt="Logo Klinik Klinika Medika Utama"
                        className="h-auto w-[190px] max-w-[20%] object-contain object-right-top"
                    />
                </header>

                {/* Judul */}
                <section className="py-3 text-center">
                    <h1 className="mt-1 text-xl leading-snug text-ink uppercase">{title}</h1>
                </section>

                {/* Identitas pasien */}
                <section className="mb-7">
                    <LetterHeading>Identitas Pasien</LetterHeading>

                    <dl className="grid grid-cols-[125px_1fr] gap-x-3 gap-y-2 text-sm">
                        {identityRows.map((row) => (
                            <div key={row.label} className="contents">
                                <dt className="text-slate-500">{row.label}</dt>
                                <dd className={row.isBold ? 'font-semibold' : 'leading-5'}>{row.value || '-'}</dd>
                            </div>
                        ))}
                    </dl>
                </section>

                {/* Isi pernyataan */}
                <section className="mb-8">
                    <LetterHeading>Pernyataan Persetujuan</LetterHeading>

                    <div className="space-y-4 text-justify text-sm leading-7">
                        {paragraphs.map((paragraph) => (
                            <p key={paragraph}>{paragraph}</p>
                        ))}
                    </div>
                </section>

                {/* Keputusan pasien */}
                <section className="mb-8 rounded-lg border border-slate-200 p-4">
                    <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">Keputusan Pasien</p>
                    <p className="mt-2 text-sm font-bold text-ink">{decisionLabel}</p>
                </section>

                {/* Tanda tangan */}
                <section className="ml-auto w-64 text-center">
                    <p className="text-sm text-slate-700">Tangofa, {dateLabel}</p>
                    <p className="mt-1 text-sm text-slate-700">Pasien yang menyatakan,</p>

                    <div className="mt-3 flex h-24 items-center justify-center">
                        {signature ? (
                            <img
                                src={signature}
                                alt="Tanda tangan pasien"
                                className="max-h-24 max-w-full object-contain"
                            />
                        ) : (
                            <span className="text-xs text-slate-300">Tanda tangan belum tersedia</span>
                        )}
                    </div>

                    <p className="border-t border-slate-700 pt-2 text-sm font-bold text-ink">{patient.fullName}</p>
                </section>

                <footer className="mt-12 border-t border-slate-200 pt-3">
                    <p className="text-center text-[10px] leading-5 text-slate-400">
                        Dokumen persetujuan pasien Klinik Klinika Medika Utama. Dokumen ini merupakan bagian dari catatan
                        pelayanan kesehatan.
                    </p>
                </footer>
            </div>
        </article>
    );
}

function LetterHeading({ children }: { children: string }) {
    return (
        <h3 className="mb-4 border-b border-slate-200 pb-2 text-sm font-bold tracking-wide text-ink uppercase">
            {children}
        </h3>
    );
}
