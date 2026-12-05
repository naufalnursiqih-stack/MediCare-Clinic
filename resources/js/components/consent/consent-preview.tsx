import { router } from '@inertiajs/react';
import { AlertCircle, ArrowLeft, ArrowRight, CheckCircle2, FileText, LoaderCircle, ShieldCheck } from 'lucide-react';
import { useState } from 'react';

import ConsentLetter from '@/components/consent/consent-letter';
import PortalFooter from '@/components/portal-footer';
import { cn, formatLongDate, localDate } from '@/lib/utils';
import type { ConsentDecision, ConsentDocumentContent, ConsentDocumentKey, PatientData } from '@/types';
import type { Patient } from '@/types/api';

type ConsentPreviewProps = {
    visitId: string;
    /** Profil pasien dari GET /api/v1/patients/me, dicetak pada surat persetujuan. */
    patient: Patient;
    /** Dokumen persetujuan untuk jenis kunjungan ini. */
    documents: ConsentDocumentContent[];
    signature: string;
    decisions: Partial<Record<ConsentDocumentKey, ConsentDecision | null>>;
    onBack: () => void;
};

function decisionLabel(decision: ConsentDecision | null | undefined): string {
    if (decision === 'AGREE') return 'Setuju';
    if (decision === 'DISAGREE') return 'Tidak Setuju';
    return 'Belum dipilih';
}

/** Data identitas pada surat persetujuan. */
function toLetterPatient(patient: Patient): PatientData {
    const region = patient.region;

    return {
        fullName: patient.fullName,
        nik: patient.nik,
        birthPlace: patient.birthPlace,
        birthDate: patient.birthDate,
        gender: patient.gender === 'L' ? 'Laki-laki' : patient.gender === 'P' ? 'Perempuan' : undefined,
        address: [patient.address, region?.villageName, region?.districtName, region?.regencyName, region?.provinceName]
            .filter(Boolean)
            .join(', '),
        companyName: patient.currentEmployment?.companyName,
        position: patient.currentEmployment?.position,
    };
}

/** Paragraf surat = pembuka + butir pernyataan + penutup. */
function letterParagraphs(document: ConsentDocumentContent): string[] {
    return [document.preamble, ...document.clauses, document.closing].filter((text): text is string => !!text);
}

/** Halaman preview: ringkasan keputusan dan surat-surat yang disetujui. */
export default function ConsentPreview({ visitId, patient, documents, signature, decisions, onBack }: ConsentPreviewProps) {
    const [isSubmitting, setIsSubmitting] = useState(false);
    const approvedDocuments = documents.filter((document) => decisions[document.key] === 'AGREE');
    const hasDeclined = documents.some((document) => decisions[document.key] === 'DISAGREE');
    const letterPatient = toLetterPatient(patient);
    const today = formatLongDate(localDate());

    /** Simpan keputusan + tanda tangan; server membalas dengan redirect ke halaman antrean. */
    function confirmAndContinue() {
        router.post(
            '/consent',
            { visitId, decisions: Object.fromEntries(documents.map((document) => [document.key, decisions[document.key]])), signature },
            {
                onStart: () => setIsSubmitting(true),
                onFinish: () => setIsSubmitting(false),
            },
        );
    }

    return (
        <section className="px-4 py-7 sm:px-8 sm:py-10">
            <div className="mx-auto max-w-4xl">
                {/* Judul */}
                <div className="mb-6">
                    <div className="mb-3 flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-royal">
                        <ShieldCheck size={23} />
                    </div>

                    <p className="text-[11px] font-semibold tracking-[0.18em] text-sky uppercase">Tahap Pendaftaran</p>
                    <h1 className="mt-1 text-2xl font-bold text-ink sm:text-3xl">Preview Dokumen Persetujuan</h1>
                    <p className="mt-2 text-sm leading-6 text-slate-500">
                        Periksa kembali keputusan dan dokumen persetujuan Anda sebelum melanjutkan.
                    </p>
                </div>

                {/* ID kunjungan */}
                <section className="mb-5 rounded-xl border border-slate-200 bg-white p-4">
                    <p className="text-xs text-slate-500">ID Kunjungan</p>
                    <p className="mt-1 text-sm font-semibold break-all text-ink">{visitId || '-'}</p>
                </section>

                {/* Ringkasan keputusan */}
                <section className="mb-6 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
                    <div className="mb-4 flex items-center gap-2">
                        <CheckCircle2 size={19} className="text-sky" />
                        <h2 className="font-bold text-ink">Ringkasan Keputusan Pasien</h2>
                    </div>

                    <div className="space-y-3">
                        {documents.map((document) => {
                            const decision = decisions[document.key];

                            return (
                                <div
                                    key={document.key}
                                    className="flex items-center justify-between gap-3 border-b border-slate-100 pb-3 last:border-0 last:pb-0"
                                >
                                    <span className="text-sm text-slate-700">{document.shortTitle}</span>
                                    <span
                                        className={cn(
                                            'shrink-0 rounded-full px-3 py-1 text-xs font-semibold',
                                            decision === 'AGREE'
                                                ? 'bg-blue-50 text-royal'
                                                : 'bg-amber-50 text-amber-700',
                                        )}
                                    >
                                        {decisionLabel(decision)}
                                    </span>
                                </div>
                            );
                        })}
                    </div>
                </section>

                {/* Surat yang disetujui */}
                <div className="mb-4 flex items-center gap-2">
                    <FileText size={19} className="text-sky" />
                    <h2 className="font-bold text-ink">Dokumen yang Disetujui</h2>
                </div>

                {approvedDocuments.length > 0 ? (
                    <div className="space-y-8">
                        {approvedDocuments.map((document) => (
                            <section key={document.key}>
                                <div className="mb-2 flex items-center justify-between gap-2">
                                    <p className="text-sm font-semibold text-ink">{document.shortTitle}</p>
                                    <span className="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-royal">
                                        Setuju
                                    </span>
                                </div>

                                <ConsentLetter
                                    title={document.letterTitle ?? document.documentTitle}
                                    patient={letterPatient}
                                    paragraphs={letterParagraphs(document)}
                                    signature={signature}
                                    dateLabel={today}
                                />
                            </section>
                        ))}
                    </div>
                ) : (
                    <div className="rounded-xl border border-slate-200 bg-white p-6 text-center">
                        <p className="text-sm text-slate-500">Tidak ada dokumen yang dipilih Setuju.</p>
                    </div>
                )}

                {/* Info bila ada yang tidak disetujui */}
                {hasDeclined && (
                    <section className="mt-8 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
                        <AlertCircle size={20} className="mt-0.5 shrink-0 text-amber-700" />
                        <div>
                            <h2 className="text-sm font-bold text-amber-900">Keputusan Tidak Setuju</h2>
                            <p className="mt-1 text-xs leading-5 text-amber-800">
                                Pilihan Tidak Setuju tetap menjadi bagian dari catatan keputusan pasien dan tidak
                                ditampilkan sebagai dokumen yang disetujui.
                            </p>
                        </div>
                    </section>
                )}

                {/* Tombol aksi */}
                <div className="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                    <button
                        type="button"
                        onClick={onBack}
                        className="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-600 transition hover:bg-slate-50"
                    >
                        <ArrowLeft size={17} />
                        Kembali ke Persetujuan
                    </button>

                    <button
                        type="button"
                        onClick={confirmAndContinue}
                        disabled={isSubmitting}
                        className="inline-flex items-center justify-center gap-2 rounded-xl bg-ink px-6 py-3 text-sm font-semibold text-white transition hover:bg-ink-dark disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {isSubmitting ? 'Menyimpan...' : 'Konfirmasi & Lanjut ke Antrian'}
                        {isSubmitting ? <LoaderCircle size={17} className="animate-spin" /> : <ArrowRight size={17} />}
                    </button>
                </div>

                <PortalFooter />
            </div>
        </section>
    );
}
