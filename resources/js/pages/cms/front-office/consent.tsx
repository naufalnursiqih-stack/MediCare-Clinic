import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, History, Undo2, XCircle } from 'lucide-react';
import { useState } from 'react';

import { QueueNumber } from '@/components/cms/clinic-ui';
import { DetailList, Panel } from '@/components/cms/ui';
import ConsentSignature from '@/components/consent/consent-signature';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { cn, formatDateTime } from '@/lib/utils';
import type { ConsentDocumentContent } from '@/types';
import type { Visit } from '@/types/clinic';

type SignedConsent = {
    document: string;
    title: string;
    version: number | null;
    decidedAt: string;
    signedVia: 'PORTAL' | 'FRONT_OFFICE';
    decidedBy: string | null;
    /** FO-2: diteruskan ke resume & PDF hasil (otomatis sesuai isi pemeriksaan, bisa diubah FO). */
    forwarded: boolean;
};
type ConsentLog = { action: string; label: string; note: string | null; actor: string; at: string };

type FrontOfficeConsentProps = {
    visit: Visit;
    /** Dokumen yang masih harus ditandatangani (dokumen tahunan yang masih berlaku tidak diminta lagi). */
    documents: ConsentDocumentContent[];
    signed: SignedConsent[];
    logs: ConsentLog[];
    canReturnToPatient: boolean;
    canCancel: boolean;
};

/**
 * Consent di meja Front Office: petugas menjelaskan, pasien membaca & menandatangani di layar FO.
 * Untuk pasien portal yang bertanya, kunjungan juga bisa dikembalikan ke HP pasien atau dibatalkan.
 */
export default function FrontOfficeConsent({ visit, documents, signed, logs, canReturnToPatient, canCancel }: FrontOfficeConsentProps) {
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [agreements, setAgreements] = useState<Record<string, boolean>>({});
    const [isSaving, setIsSaving] = useState(false);
    const allAgreed = documents.every((document) => agreements[document.key]);

    function save(signature: string) {
        router.post(`/cms/front-office/kunjungan/${visit.id}/consent`, { agreements, signature }, { onStart: () => setIsSaving(true), onFinish: () => setIsSaving(false) });
    }

    return (
        <CmsLayout
            title={`Persetujuan Pasien · ${visit.patient.name}`}
            description="Jelaskan setiap dokumen kepada pasien. Pasien mencentang dan menandatangani langsung di layar ini."
            actions={
                <Link href="/cms/front-office/pendaftaran" className={buttonClass.secondary}>
                    <ArrowLeft size={16} />
                    Pendaftaran
                </Link>
            }
        >
            <div className="grid gap-4 sm:gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                <div className="space-y-6">
                    {documents.length === 0 ? (
                        <Panel>
                            <p className="text-sm text-slate-600">Semua persetujuan untuk kunjungan ini sudah berlaku (persetujuan tahunan masih aktif).</p>
                            <button
                                type="button"
                                disabled={isSaving}
                                onClick={() => router.post(`/cms/front-office/kunjungan/${visit.id}/consent`, {}, { onStart: () => setIsSaving(true), onFinish: () => setIsSaving(false) })}
                                className={cn(buttonClass.primary, 'mt-4')}
                            >
                                <CheckCircle2 size={16} />
                                Lanjutkan
                            </button>
                        </Panel>
                    ) : (
                        documents.map((document, index) => (
                            <Panel key={document.key} title={`${index + 1}. ${document.shortTitle}`}>
                                <details className="group">
                                    <summary className="cursor-pointer text-sm font-semibold text-primary">Tampilkan isi dokumen (versi {document.version})</summary>
                                    <div className="mt-3 space-y-3 text-sm leading-6 text-slate-700">
                                        <p className="font-bold text-navy uppercase">{document.documentTitle}</p>
                                        {document.preamble && <p>{document.preamble}</p>}
                                        {document.numbered ? (
                                            <ol className="list-decimal space-y-2 pl-5">
                                                {document.clauses.map((clause) => (
                                                    <li key={clause}>{clause}</li>
                                                ))}
                                            </ol>
                                        ) : (
                                            document.clauses.map((clause) => <p key={clause}>{clause}</p>)
                                        )}
                                        {document.closing && <p>{document.closing}</p>}
                                    </div>
                                </details>
                                <label className={cn('mt-4 flex cursor-pointer items-start gap-3 rounded-lg border px-3 py-3 text-sm', agreements[document.key] ? 'border-primary bg-primary-soft font-semibold text-navy' : 'border-line text-slate-600')}>
                                    <input
                                        type="checkbox"
                                        checked={!!agreements[document.key]}
                                        onChange={(event) => setAgreements((current) => ({ ...current, [document.key]: event.target.checked }))}
                                        className="mt-0.5 h-4 w-4"
                                    />
                                    Pasien telah membaca/dijelaskan dan menyetujui dokumen ini
                                </label>
                                {errors[`agreements.${document.key}`] && <p className="mt-1 text-xs font-semibold text-red-600">{errors[`agreements.${document.key}`]}</p>}
                            </Panel>
                        ))
                    )}

                    {documents.length > 0 &&
                        (allAgreed ? (
                            <ConsentSignature submitLabel={isSaving ? 'Menyimpan...' : 'Simpan persetujuan'} disabled={isSaving} onPreview={save} />
                        ) : (
                            <p className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Tanda tangan muncul setelah seluruh dokumen disetujui pasien.</p>
                        ))}
                    {(errors.signature || errors.agreements || errors.visit) && <p className="text-sm font-semibold text-red-600">{errors.signature ?? errors.agreements ?? errors.visit}</p>}
                </div>

                <aside className="space-y-6 xl:sticky xl:top-6 xl:self-start">
                    <Panel>
                        <div className="mb-3 flex items-center gap-2">
                            <QueueNumber value={visit.queueNumber} purpose={visit.purpose} />
                            <span className="text-sm font-semibold text-navy">{visit.patient.name}</span>
                        </div>
                        <DetailList
                            items={[
                                ['Status', visit.statusLabel],
                                ['Perusahaan', visit.patient.companyName],
                                ['NIK', visit.patient.nik],
                            ]}
                        />
                    </Panel>

                    {signed.length > 0 && (
                        <Panel title="Sudah disetujui">
                            <p className="-mt-2 mb-3 text-xs text-slate-500">Centang &quot;Teruskan ke resume&quot; untuk consent yang ditampilkan di resume dan PDF hasil. Otomatis sesuai isi pemeriksaan; perubahan hanya untuk pasien ini.</p>
                            <ul className="space-y-2 text-sm">
                                {signed.map((consent) => (
                                    <li key={consent.document} className="flex items-start gap-2">
                                        <CheckCircle2 size={15} className="mt-0.5 shrink-0 text-emerald-600" />
                                        <span>
                                            {consent.title} <span className="text-xs text-slate-500">v{consent.version ?? '-'}</span>
                                            <span className="block text-xs text-slate-500">
                                                {formatDateTime(consent.decidedAt)} · {consent.signedVia === 'FRONT_OFFICE' ? `meja FO (${consent.decidedBy ?? '-'})` : 'portal'}
                                            </span>
                                        </span>
                                        <label className="ml-auto flex shrink-0 cursor-pointer items-center gap-1.5 text-xs font-semibold text-navy">
                                            <input
                                                type="checkbox"
                                                checked={consent.forwarded}
                                                onChange={(event) =>
                                                    router.patch(`/cms/front-office/kunjungan/${visit.id}/consent/${consent.document}/resume`, { forwarded: event.target.checked }, { preserveScroll: true })
                                                }
                                                className="h-4 w-4 accent-primary"
                                            />
                                            Teruskan ke resume
                                        </label>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}

                    {(canReturnToPatient || canCancel) && <VisitActions visitId={visit.id} canReturnToPatient={canReturnToPatient} canCancel={canCancel} />}

                    {logs.length > 0 && (
                        <Panel title="Riwayat consent">
                            <ul className="space-y-3 text-sm">
                                {logs.map((log, index) => (
                                    <li key={index} className="flex items-start gap-2">
                                        <History size={15} className="mt-0.5 shrink-0 text-slate-400" />
                                        <span>
                                            <span className="font-semibold text-navy">{log.label}</span>
                                            {log.note && <span className="block text-slate-600">&quot;{log.note}&quot;</span>}
                                            <span className="block text-xs text-slate-500">
                                                {formatDateTime(log.at)} · {log.actor}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                </aside>
            </div>
        </CmsLayout>
    );
}

/** Kembalikan ke pasien (isi ulang di HP) atau batalkan kunjungan dengan alasan. */
function VisitActions({ visitId, canReturnToPatient, canCancel }: { visitId: string; canReturnToPatient: boolean; canCancel: boolean }) {
    const form = useForm({ note: '' });

    return (
        <Panel title="Tindakan lain">
            <label htmlFor="consent-note" className="text-xs font-semibold text-slate-600">
                Catatan / alasan
            </label>
            <textarea id="consent-note" rows={2} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} className={cn(inputClass(form.errors.note), 'mt-1')} />
            {form.errors.note && <p className="mt-1 text-xs font-semibold text-red-600">{form.errors.note}</p>}
            <div className="mt-3 flex flex-col gap-2">
                {canReturnToPatient && (
                    <button type="button" disabled={form.processing} onClick={() => form.post(`/cms/front-office/kunjungan/${visitId}/consent/kembalikan`)} className={buttonClass.secondary}>
                        <Undo2 size={16} />
                        Kembalikan ke pasien (isi ulang di HP)
                    </button>
                )}
                {canCancel && (
                    <button
                        type="button"
                        disabled={form.processing}
                        onClick={() => window.confirm('Batalkan kunjungan ini?') && form.post(`/cms/front-office/kunjungan/${visitId}/batal`)}
                        className={cn(buttonClass.secondary, 'text-red-700')}
                    >
                        <XCircle size={16} />
                        Batalkan kunjungan
                    </button>
                )}
            </div>
        </Panel>
    );
}
