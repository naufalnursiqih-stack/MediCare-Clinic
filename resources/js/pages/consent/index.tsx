import { Head, router } from '@inertiajs/react';
import { AlertCircle, Building2, CheckCircle2, ClipboardList, FileText, HeartPulse, HelpCircle, LoaderCircle, Pill, ShieldCheck, Stethoscope, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import ConsentChoiceCard from '@/components/consent/consent-choice-card';
import { useConsent } from '@/components/consent/consent-context';
import ConsentPreview from '@/components/consent/consent-preview';
import ConsentSignature from '@/components/consent/consent-signature';
import PortalFooter from '@/components/portal-footer';
import ConsentLayout from '@/layouts/consent-layout';
import PatientLayout from '@/layouts/patient-layout';
import { withVisitId } from '@/lib/utils';
import type { ConsentDocumentContent } from '@/types';
import type { Patient } from '@/types/api';

/** Ikon dokumen bawaan; dokumen lain dari Master Consent memakai ikon umum. */
const documentIcons: Record<string, LucideIcon> = {
    mcu: ClipboardList,
    hiv: HeartPulse,
    narkoba: Pill,
    umum: Stethoscope,
    pelepasan: Building2,
};

type ConsentIndexProps = {
    visitId: string;
    purpose: 'MCU' | 'GENERAL';
    /** Dokumen yang masih harus disetujui (versi aktif dari Master Consent). */
    documents: ConsentDocumentContent[];
    patient: Patient;
};

export default function ConsentIndex({ visitId, documents, patient }: ConsentIndexProps) {
    const { decisions, setDecision, signature, setSignature, isPreviewOpen, setIsPreviewOpen } = useConsent();

    const totalCount = documents.length;
    const completedCount = documents.filter((document) => decisions[document.key]).length;
    const remainingCount = totalCount - completedCount;

    if (isPreviewOpen && signature) {
        return (
            <PatientLayout className="bg-surface-alt">
                <Head title="Preview Persetujuan" />
                <ConsentPreview
                    visitId={visitId}
                    patient={patient}
                    documents={documents}
                    signature={signature}
                    decisions={decisions}
                    onBack={() => setIsPreviewOpen(false)}
                />
            </PatientLayout>
        );
    }

    return (
        <PatientLayout className="bg-surface-alt px-5 pt-7 pb-10 sm:px-8 sm:pt-9">
            <Head title="Persetujuan Pasien" />

            <div className="mx-auto w-full max-w-3xl">
                {/* Judul */}
                <div className="mb-6">
                    <div className="mb-3 flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-royal">
                        <ShieldCheck size={23} />
                    </div>
                    <p className="mb-1 text-[11px] font-semibold tracking-[0.18em] text-sky uppercase">
                        Tahap Pendaftaran
                    </p>
                    <h1 className="text-2xl font-bold tracking-tight text-ink sm:text-3xl">Persetujuan Pasien</h1>
                    <p className="mt-2 max-w-2xl text-sm leading-6 text-slate-500">
                        Silakan membaca setiap dokumen. Semua persetujuan wajib disetujui untuk melanjutkan pendaftaran.
                    </p>
                </div>

                <InfoBox icon={<FileText size={20} className="mt-0.5 shrink-0 text-royal" />} title="Petunjuk pengisian">
                    Buka setiap dokumen untuk membaca informasinya, lalu centang &quot;Saya telah membaca dan menyetujui&quot;.
                    Bila ada yang belum jelas atau Anda belum setuju, tekan tombol &quot;Saya belum setuju / ada pertanyaan&quot; di
                    bawah dan petugas Front Office akan menjelaskan.
                </InfoBox>

                {/* Progres */}
                <section className="mb-4 rounded-xl border border-slate-200 bg-white p-4">
                    <div className="flex items-center justify-between gap-3">
                        <div>
                            <h2 className="text-sm font-bold text-ink">Daftar Persetujuan</h2>
                            <p className="mt-1 text-xs text-slate-500">Setujui seluruh dokumen untuk melanjutkan.</p>
                        </div>
                        <span className="shrink-0 rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-royal">
                            {completedCount} dari {totalCount}
                        </span>
                    </div>

                    <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100">
                        <div
                            className="h-full rounded-full bg-sky transition-all duration-300"
                            style={{ width: `${(completedCount / totalCount) * 100}%` }}
                        />
                    </div>
                </section>

                {/* Kartu persetujuan */}
                <div className="space-y-3">
                    {documents.map((document, index) => (
                        <ConsentChoiceCard
                            key={document.key}
                            name={`${document.key}Consent`}
                            number={String(index + 1).padStart(2, '0')}
                            title={document.shortTitle}
                            description={document.summary}
                            icon={documentIcons[document.key] ?? FileText}
                            documentUrl={withVisitId(`/consent/${document.key}`, visitId)}
                            agreed={decisions[document.key] === 'AGREE'}
                            onChange={(agreed) => setDecision(document.key, agreed ? 'AGREE' : null)}
                        />
                    ))}
                </div>

                <section className="mt-5 flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-4">
                    <CheckCircle2 size={20} className="mt-0.5 shrink-0 text-royal" />
                    <div>
                        <h2 className="text-sm font-bold text-ink">Langkah selanjutnya</h2>
                        <p className="mt-1 text-sm leading-5 text-slate-500">
                            Setelah seluruh dokumen disetujui, Anda akan diminta membubuhkan tanda tangan digital dan
                            memeriksa kembali dokumen persetujuan.
                        </p>
                    </div>
                </section>

                {remainingCount === 0 ? (
                    <ConsentSignature
                        onPreview={(image) => {
                            setSignature(image);
                            setIsPreviewOpen(true);
                        }}
                    />
                ) : (
                    <div className="mt-5 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
                        <AlertCircle size={19} className="mt-0.5 shrink-0 text-amber-600" />
                        <p className="text-sm leading-5 text-amber-800">
                            Masih ada {remainingCount} dokumen yang belum disetujui. Setujui seluruh dokumen sebelum
                            melanjutkan ke tanda tangan digital.
                        </p>
                    </div>
                )}

                <QuestionBox visitId={visitId} />

                <PortalFooter />
            </div>
        </PatientLayout>
    );
}

/**
 * "Saya belum setuju / ada pertanyaan": kunjungan ditandai perlu penjelasan dan pasien diarahkan
 * ke meja Front Office (tanpa nomor antrean).
 */
function QuestionBox({ visitId }: { visitId: string }) {
    const [isOpen, setIsOpen] = useState(false);
    const [note, setNote] = useState('');
    const [isSending, setIsSending] = useState(false);

    function send() {
        router.post('/consent/tanya', { visitId, note }, { onStart: () => setIsSending(true), onFinish: () => setIsSending(false) });
    }

    return (
        <section className="mt-6 rounded-xl border border-slate-200 bg-white p-4">
            {isOpen ? (
                <div>
                    <label htmlFor="consent-question" className="text-sm font-semibold text-ink">
                        Apa yang ingin Anda tanyakan? (opsional)
                    </label>
                    <textarea
                        id="consent-question"
                        rows={3}
                        maxLength={500}
                        value={note}
                        onChange={(event) => setNote(event.target.value)}
                        className="mt-2 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-sky"
                        placeholder="Contoh: saya ingin bertanya tentang pemeriksaan HIV"
                    />
                    <div className="mt-3 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" onClick={() => setIsOpen(false)} className="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600">
                            Batal
                        </button>
                        <button type="button" disabled={isSending} onClick={send} className="inline-flex items-center justify-center gap-2 rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50">
                            {isSending && <LoaderCircle size={16} className="animate-spin" />}
                            Kirim & menuju Front Office
                        </button>
                    </div>
                </div>
            ) : (
                <button type="button" onClick={() => setIsOpen(true)} className="flex w-full items-center gap-3 text-left">
                    <HelpCircle size={20} className="shrink-0 text-amber-600" />
                    <span>
                        <span className="block text-sm font-semibold text-ink">Saya belum setuju / ada pertanyaan</span>
                        <span className="block text-xs text-slate-500">Petugas Front Office akan menjelaskan sebelum Anda melanjutkan.</span>
                    </span>
                </button>
            )}
        </section>
    );
}

ConsentIndex.layout = (page: ReactNode) => <ConsentLayout>{page}</ConsentLayout>;

type InfoBoxProps = {
    icon: ReactNode;
    title: string;
    children: ReactNode;
};

function InfoBox({ icon, title, children }: InfoBoxProps) {
    return (
        <div className="mb-5 flex items-start gap-3 rounded-xl border border-blue-100 bg-blue-50/80 p-4">
            {icon}
            <div>
                <p className="text-sm font-semibold text-ink">{title}</p>
                <p className="mt-1 text-sm leading-5 text-slate-600">{children}</p>
            </div>
        </div>
    );
}
