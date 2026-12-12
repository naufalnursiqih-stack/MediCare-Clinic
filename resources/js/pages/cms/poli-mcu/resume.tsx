import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, FileText, LoaderCircle } from 'lucide-react';
import { Fragment, useState, type FormEvent } from 'react';

import { AutoBox, EmptyState, FitBadge, FlagBadge, PillToggleList, QueueNumber, Segmented } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import { AttachmentViewer, RevisionHistory } from '@/components/cms/unit-ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { genderLabel, workAreaLabel } from '@/lib/clinic';
import { cn, formatDateTime, formatLongDate, localDate } from '@/lib/utils';
import type { FitStatus, Option, PendingFollowUp, ResultFlag, Visit } from '@/types/clinic';
import type { StationAttachment, StationRevisionRow } from '@/types/units';

type ResumeDetail = Visit & {
    isComplete: boolean;
    pendingFollowUps: PendingFollowUp[];
    examination: { bmi: number | null; bloodPressure: string | null; exposures: string[]; smoking: string | null; physicalFindings: Record<string, string> } | null;
    suggestion: {
        decision: FitStatus;
        decisionLabel: string;
        findings: { station: string; label: string; result: string | null; flag: ResultFlag }[];
        notes: string;
        followUpPoli: string | null;
        restrictions: string[];
    };
    decided: { decision: FitStatus; restrictions: string[]; notes: string | null; followUpPoli: string | null; certificateNumber: string; handedOverAt: string | null } | null;
    /** Hasil direvisi unit setelah sertifikat terbit. */
    review: { reason: string | null; requestedAt: string } | null;
    /** FO-2: consent yang diteruskan FO ke resume. */
    consents: { document: string; title: string; version: number | null; decision: string; decidedAt: string | null; signedVia: string }[];
    /** FO-3: hasil tes kehamilan dari Lab. */
    pregnancyTest: { value: string; flag: string | null } | null;
    /** FO-4: isi pemeriksaan yang disesuaikan FO. */
    examinationChanges: { added: string[]; removed: string[] } | null;
    revisions: StationRevisionRow[];
    /** Resume Medis & Ringkasan: tersimpan, atau disusun otomatis dari hasil unit. */
    medicalSummary: Record<string, string>;
    /** Centang "Lampiran" pada Ringkasan. */
    summaryAttachments: string[];
    /** Penunjang medis: hasil tiap unit untuk tombol "Lihat hasil". */
    units: UnitResult[];
};

type UnitResult = {
    code: string;
    label: string;
    unit: string;
    isDone: boolean;
    notPerformed: string | null;
    documentNumber: string | null;
    result: string | null;
    reading: string | null;
    readingNotes: string | null;
    nurseNotes: string | null;
    performedBy: string | null;
    readBy: string | null;
    measurementSummary: string | null;
    labItems: { name?: string; value?: string; unit?: string | null; reference?: string | null; category?: string | null; flag?: string }[];
    attachments: StationAttachment[];
};

type SummaryGroup = { title: string; fields: { key: string; label: string }[] };
type AttachmentGroup = { title: string; items: { key: string; label: string }[] };

type ReviewItem = Visit & { reviewReason: string | null; reviewRequestedAt: string | null };

type ResumeProps = {
    needsReview: ReviewItem[];
    ready: (Visit & { suggestion: FitStatus })[];
    decidedToday: Visit[];
    visit: ResumeDetail | null;
    fitStatuses: Option[];
    restrictionOptions: string[];
    followUpPolis: string[];
    summaryGroups: SummaryGroup[];
    attachmentGroups: AttachmentGroup[];
};

/** Resume & Fit to Work: hasil semua stasiun terkumpul, sistem memberi usulan, keputusan akhir di dokter. */
export default function Resume({ needsReview, ready, decidedToday, visit, fitStatuses, restrictionOptions, followUpPolis, summaryGroups, attachmentGroups }: ResumeProps) {
    return (
        <CmsLayout title="Resume & Fit to Work" description="Hasil tiap stasiun terkumpul otomatis. Sistem memberi usulan — keputusan akhir tetap di dokter.">
            <div className="grid gap-4 sm:gap-6 xl:grid-cols-[320px_1fr]">
                <div className="space-y-6">
                    {needsReview.length > 0 && (
                        <Panel title={`Perlu ditinjau ulang (${needsReview.length})`} className="border-amber-300">
                            <p className="-mt-2 mb-2 text-xs text-slate-500">Hasil unit direvisi setelah sertifikat terbit.</p>
                            <ul className="divide-y divide-slate-100">
                                {needsReview.map((item) => (
                                    <li key={item.id}>
                                        <Link href={`/cms/poli-mcu/resume/${item.id}`} className={cn('block rounded-lg px-2 py-2.5 text-sm', visit?.id === item.id && 'bg-amber-50')}>
                                            <span className="flex items-center gap-2">
                                                <AlertTriangle size={14} className="shrink-0 text-amber-600" />
                                                <span className="min-w-0 flex-1 truncate font-medium text-navy">{item.patient.name}</span>
                                            </span>
                                            <span className="mt-0.5 block truncate pl-6 text-xs text-slate-500">{item.reviewReason}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}

                    <Panel title={`Siap resume (${ready.length})`}>
                        {ready.length === 0 ? (
                            <p className="text-sm text-slate-500">Belum ada peserta yang selesai semua stasiun.</p>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {ready.map((item) => (
                                    <li key={item.id}>
                                        <Link href={`/cms/poli-mcu/resume/${item.id}`} className={cn('flex items-center gap-3 rounded-lg px-2 py-2.5 text-sm', visit?.id === item.id && 'bg-primary-soft')}>
                                            <QueueNumber value={item.queueNumber} />
                                            <span className="min-w-0 flex-1 truncate font-medium text-navy">{item.patient.name}</span>
                                            <FitBadge decision={item.suggestion} />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    <Panel
                        title="Sudah ditetapkan hari ini"
                        actions={
                            <Link href="/cms/poli-mcu/riwayat" className="text-xs font-semibold text-primary hover:underline">
                                Riwayat MCU
                            </Link>
                        }
                    >
                        {decidedToday.length === 0 ? (
                            <p className="text-sm text-slate-500">Belum ada.</p>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {decidedToday.map((item) => (
                                    <li key={item.id} className="flex items-center gap-3 py-2.5 text-sm">
                                        <span className="min-w-0 flex-1 truncate font-medium text-navy">{item.patient.name}</span>
                                        <FitBadge decision={item.fitToWork?.decision} />
                                        <Link href={`/cms/poli-mcu/sertifikat/${item.id}`} className="rounded-lg p-1.5 text-slate-400 hover:text-primary" title="Lihat sertifikat">
                                            <FileText size={16} />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>

                {visit ? (
                    <ResumeDetailPanel key={visit.id} visit={visit} fitStatuses={fitStatuses} restrictionOptions={restrictionOptions} followUpPolis={followUpPolis} summaryGroups={summaryGroups} attachmentGroups={attachmentGroups} />
                ) : (
                    <Panel>
                        <EmptyState>
                            Belum ada peserta yang menyelesaikan semua stasiun.
                            <br />
                            <Link href="/cms/poli-mcu/monitoring" className={cn(buttonClass.secondary, 'mt-4')}>
                                Lihat monitoring
                            </Link>
                        </EmptyState>
                    </Panel>
                )}
            </div>
        </CmsLayout>
    );
}

function ResumeDetailPanel({ visit, fitStatuses, restrictionOptions, followUpPolis, summaryGroups, attachmentGroups }: { visit: ResumeDetail; fitStatuses: Option[]; restrictionOptions: string[]; followUpPolis: string[]; summaryGroups: SummaryGroup[]; attachmentGroups: AttachmentGroup[] }) {
    const form = useForm({
        decision: visit.decided?.decision ?? visit.suggestion.decision,
        restrictions: visit.decided?.restrictions ?? visit.suggestion.restrictions,
        notes: visit.decided?.notes ?? visit.suggestion.notes,
        follow_up_poli: visit.decided?.followUpPoli ?? visit.suggestion.followUpPoli ?? '',
        medical_summary: visit.medicalSummary,
        summary_attachments: visit.summaryAttachments,
        revision_reason: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const [openUnit, setOpenUnit] = useState<UnitResult | null>(null);
    const isRevision = visit.decided !== null;

    const followUpDate = localDate(7);

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform(({ revision_reason, ...data }) => (isRevision ? { ...data, revision_reason } : data));
        form.post(`/cms/poli-mcu/resume/${visit.id}`);
    }

    return (
        <div className="space-y-6">
            <Panel>
                <div className="flex flex-wrap items-center gap-4">
                    <div className="min-w-60 flex-1">
                        <p className="text-lg font-bold text-navy">{visit.patient.name}</p>
                        <p className="text-xs text-slate-500">
                            RM {visit.patient.medicalRecordNumber ?? '-'} · {visit.patient.age ?? '-'} th · {genderLabel(visit.patient.gender)} · {visit.patient.jobPosition ?? '-'} ({workAreaLabel(visit.patient.workArea)})
                        </p>
                        <p className="text-xs text-slate-500">{visit.patient.companyName ?? 'Umum'}</p>
                    </div>
                    <div className="text-right text-xs text-slate-500">
                        <p>
                            {visit.mcuTypeLabel} · {visit.packageName}
                        </p>
                        <div className="mt-1">
                            <QueueNumber value={visit.queueNumber} />
                        </div>
                    </div>
                </div>
            </Panel>

            {openUnit && <UnitResultModal unit={openUnit} onClose={() => setOpenUnit(null)} />}

            <Panel
                title="Hasil pemeriksaan"
                actions={
                    <a href={`/cms/poli-mcu/laporan/${visit.id}`} target="_blank" rel="noreferrer" className={buttonClass.secondary}>
                        <FileText size={16} />
                        Laporan MCU (PDF)
                    </a>
                }
            >
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="border-b border-line text-xs text-slate-500 uppercase">
                                <th className="px-2 py-2">Stasiun</th>
                                <th className="px-2 py-2">Hasil</th>
                                <th className="px-2 py-2">Status</th>
                                <th className="px-2 py-2" />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {/* Visus sudah tampil di baris Pemeriksaan Fisik (bagian Mata), jadi barisnya sendiri disembunyikan. */}
                            {(visit.stations ?? []).filter((station) => station.code !== 'MTA').map((station) => (
                                <tr key={station.id} className={cn(station.flag && station.flag !== 'NORMAL' && 'bg-amber-50/40')}>
                                    <td className="px-2 py-2">
                                        <p className="font-semibold text-navy">{station.label}</p>
                                        <p className="text-xs text-slate-500">{station.unit}</p>
                                    </td>
                                    <td className="px-2 py-2">{station.status === 'DONE' ? station.result : <span className="text-slate-400">Belum diperiksa</span>}</td>
                                    <td className="px-2 py-2">
                                        <FlagBadge flag={station.status === 'DONE' ? station.flag : null} />
                                    </td>
                                    <td className="px-2 py-2 text-right">
                                        {(() => {
                                            const unit = visit.units.find((item) => item.code === station.code);

                                            return unit && (unit.isDone || unit.notPerformed) ? (
                                                <button type="button" onClick={() => setOpenUnit(unit)} className={cn(buttonClass.secondary, 'px-3 py-1.5 text-xs')}>
                                                    Lihat hasil
                                                </button>
                                            ) : null;
                                        })()}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {visit.examination && (
                    <p className="mt-3 text-xs text-slate-500">
                        IMT {visit.examination.bmi?.toString().replace('.', ',') ?? '-'} · TD {visit.examination.bloodPressure ?? '-'} · Merokok: {visit.examination.smoking ?? '-'} · Paparan: {visit.examination.exposures.join(', ') || '-'}
                    </p>
                )}
            </Panel>

            {visit.review && (
                <div className="mb-6 flex flex-wrap items-center gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <AlertTriangle size={18} className="shrink-0" />
                    <p className="mr-auto">
                        <b>Perlu ditinjau ulang:</b> {visit.review.reason}. Bila kesimpulan berubah, terbitkan revisi (sertifikat lama berstatus DICABUT).
                        {visit.decided?.handedOverAt && ' Sertifikat lama sudah diserahkan ke perusahaan; kirimkan revisinya.'}
                    </p>
                    <button type="button" onClick={() => router.post(`/cms/poli-mcu/resume/${visit.id}/tinjau`)} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                        Kesimpulan tetap
                    </button>
                </div>
            )}

            {visit.pregnancyTest && (
                <p className={cn('mb-6 rounded-xl border px-4 py-3 text-sm', /positif|\+|reaktif/i.test(visit.pregnancyTest.value) ? 'border-red-300 bg-red-50 font-semibold text-red-800' : 'border-line bg-surface text-slate-700')}>
                    Tes kehamilan: {visit.pregnancyTest.value}
                    {/positif|\+|reaktif/i.test(visit.pregnancyTest.value) && ' — pertimbangkan hasil Rontgen/treadmill yang sudah dilakukan.'}
                </p>
            )}

            {visit.examinationChanges && (
                <p className="mb-6 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-slate-700">
                    Isi pemeriksaan disesuaikan FO:
                    {visit.examinationChanges.added.length > 0 && ` ditambah ${visit.examinationChanges.added.join(', ')}.`}
                    {visit.examinationChanges.removed.length > 0 && ` dikurangi ${visit.examinationChanges.removed.join(', ')}.`}
                </p>
            )}

            {visit.pendingFollowUps.length > 0 && (
                <p className="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    <b>Resume berstatus DRAF.</b> Menunggu hasil {visit.pendingFollowUps.map((item) => `${item.station} (${item.plan === 'SUSULAN' ? 'susulan' : 'rujukan'})`).join(', ')}. Hasil
                    diserahkan ke Front Office lalu diisi oleh unit terkait; status draf hilang otomatis.
                </p>
            )}

            <form onSubmit={handleSubmit}>
                <Panel title="Resume Medis & Ringkasan" className="mb-6">
                    <p className="-mt-2 mb-4 text-xs text-slate-500">Terisi otomatis dari hasil tiap unit dan anamnesa. Koreksi bila perlu; isian ini dicetak di laporan MCU.</p>
                    <div className="space-y-5">
                        {summaryGroups.map((group) => (
                            <fieldset key={group.title}>
                                <legend className="mb-2 text-sm font-bold text-navy">{group.title}</legend>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {group.fields.map((field) => {
                                        const error = errors[`medical_summary.${field.key}`];
                                        const isWide = field.key === 'advice' || field.key === 'lab_hematology';

                                        return (
                                            <Fragment key={field.key}>
                                            <div className={cn(isWide && 'sm:col-span-2')}>
                                                <FormField id={`summary-${field.key}`} label={field.label} error={error}>
                                                    <textarea
                                                        id={`summary-${field.key}`}
                                                        rows={isWide ? 2 : 1}
                                                        value={form.data.medical_summary[field.key] ?? ''}
                                                        onChange={(event) => form.setData('medical_summary', { ...form.data.medical_summary, [field.key]: event.target.value })}
                                                        maxLength={1000}
                                                        className={inputClass(error, 'resize-y')}
                                                    />
                                                </FormField>
                                            </div>
                                            {/* Formulir lama: centang lampiran Lab & X-Ray dan pemeriksaan khusus setelah "Penyakit saat ini". */}
                                            {field.key === 'current_illness' &&
                                                attachmentGroups.map((attachmentGroup) => (
                                                    <div key={attachmentGroup.title} className="sm:col-span-2">
                                                        <p className="mb-1 text-sm font-medium text-slate-700">{attachmentGroup.title} · lampiran</p>
                                                        <div className="flex flex-wrap gap-x-6 gap-y-2">
                                                            {attachmentGroup.items.map((item) => (
                                                                <label key={item.key} className="flex cursor-pointer items-center gap-2 text-sm text-slate-700">
                                                                    <input
                                                                        type="checkbox"
                                                                        checked={form.data.summary_attachments.includes(item.key)}
                                                                        onChange={(event) =>
                                                                            form.setData(
                                                                                'summary_attachments',
                                                                                event.target.checked ? [...form.data.summary_attachments, item.key] : form.data.summary_attachments.filter((key) => key !== item.key),
                                                                            )
                                                                        }
                                                                        className="h-4 w-4 accent-primary"
                                                                    />
                                                                    {item.label}
                                                                </label>
                                                            ))}
                                                        </div>
                                                    </div>
                                                ))}
                                            </Fragment>
                                        );
                                    })}
                                </div>
                            </fieldset>
                        ))}
                    </div>
                </Panel>

                <Panel title="Keputusan Fit to Work">
                    <div className="space-y-5">
                        <div className="flex flex-wrap items-center gap-3 rounded-xl bg-surface p-4">
                            <div>
                                <p className="text-xs text-slate-500">Usulan sistem</p>
                                <FitBadge decision={visit.suggestion.decision} />
                            </div>
                            <p className="flex-1 text-sm text-slate-600">
                                {visit.suggestion.findings.length
                                    ? `Berdasarkan ${visit.suggestion.findings.map((finding) => finding.label).join(', ')} yang perlu perhatian.`
                                    : 'Semua hasil dalam batas normal.'}
                            </p>
                        </div>

                        <FormField id="decision" label="Keputusan dokter" error={form.errors.decision}>
                            <Segmented value={form.data.decision} onChange={(value) => form.setData('decision', value as FitStatus)} options={fitStatuses} />
                        </FormField>

                        {form.data.decision !== 'FIT' && (
                            <FormField id="restrictions" label="Restriksi kerja" error={form.errors.restrictions}>
                                <PillToggleList options={restrictionOptions} selected={form.data.restrictions} onChange={(values) => form.setData('restrictions', values)} />
                            </FormField>
                        )}

                        <FormField id="notes" label="Catatan & rekomendasi (disusun otomatis)" error={form.errors.notes}>
                            <textarea id="notes" rows={4} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} className={inputClass(form.errors.notes)} />
                        </FormField>

                        <FormField id="follow_up_poli" label="Kontrol lanjutan" error={form.errors.follow_up_poli}>
                            <select id="follow_up_poli" value={form.data.follow_up_poli} onChange={(event) => form.setData('follow_up_poli', event.target.value)} className={inputClass(form.errors.follow_up_poli)}>
                                <option value="">Tidak perlu</option>
                                {followUpPolis.map((poli) => (
                                    <option key={poli}>{poli}</option>
                                ))}
                            </select>
                        </FormField>

                        <AutoBox
                            rows={[
                                ['Jadwal kontrol', form.data.follow_up_poli ? `${form.data.follow_up_poli} · ${formatLongDate(followUpDate)}` : 'Tidak perlu'],
                                ['Pengingat WA', form.data.follow_up_poli ? 'Muncul di beranda Front Office H-1' : '-'],
                            ]}
                        />

                        {isRevision && (
                            <FormField id="revision_reason" label={`Alasan revisi sertifikat ${visit.decided?.certificateNumber ?? ''} (wajib bila diubah)`} error={form.errors.revision_reason}>
                                <textarea
                                    id="revision_reason"
                                    rows={2}
                                    value={form.data.revision_reason}
                                    onChange={(event) => form.setData('revision_reason', event.target.value)}
                                    placeholder="Mis. hasil spirometri direvisi, kesimpulan berubah menjadi Fit with Note"
                                    className={inputClass(form.errors.revision_reason)}
                                />
                            </FormField>
                        )}

                        <div className="flex flex-wrap justify-end gap-3 border-t border-line pt-4">
                            {visit.fitToWork && (
                                <Link href={`/cms/poli-mcu/sertifikat/${visit.id}`} className={buttonClass.secondary}>
                                    <FileText size={16} />
                                    Lihat sertifikat
                                </Link>
                            )}
                            <button type="submit" disabled={form.processing || !visit.isComplete} className={buttonClass.primary}>
                                {form.processing ? <LoaderCircle size={16} className="animate-spin" /> : <CheckCircle2 size={16} />}
                                {visit.fitToWork ? 'Terbitkan revisi sertifikat' : 'Tetapkan & terbitkan sertifikat'}
                            </button>
                        </div>
                    </div>
                </Panel>
            </form>

            {visit.consents.length > 0 && (
                <Panel title="Persetujuan (consent)" className="mt-6">
                    <ul className="space-y-1.5 text-sm">
                        {visit.consents.map((consent) => (
                            <li key={consent.document} className="flex flex-wrap justify-between gap-2">
                                <span>
                                    {consent.title} <span className="text-xs text-slate-500">v{consent.version ?? '-'}</span>
                                </span>
                                <span className="text-xs text-slate-500">
                                    {consent.decision === 'AGREE' ? 'Setuju' : consent.decision} · {consent.decidedAt ? formatDateTime(consent.decidedAt) : '-'} ·{' '}
                                    {consent.signedVia === 'FRONT_OFFICE' ? 'meja FO' : 'portal'}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}

            <RevisionHistory revisions={visit.revisions} />
        </div>
    );
}

/** Hasil satu unit penunjang (seperti "Lihat hasil" di aplikasi lama): tabel lab, kesimpulan dokter, dan file hasil alat. */
function UnitResultModal({ unit, onClose }: { unit: UnitResult; onClose: () => void }) {
    const rows: [string, string | null][] = [
        ['No. dokumen', unit.documentNumber],
        ['Pengukuran', unit.measurementSummary],
        ['Kesimpulan', unit.reading ?? unit.result],
        ['Keterangan dokter', unit.readingNotes],
        ['Catatan nakes', unit.nurseNotes],
        ['Petugas', unit.performedBy],
        ['Dokter pembaca', unit.readBy],
    ];

    return (
        <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4" onClick={onClose} role="dialog" aria-modal="true" aria-label={`Hasil ${unit.label}`}>
            <div className="w-full max-w-4xl rounded-2xl bg-white shadow-xl" onClick={(event) => event.stopPropagation()}>
                <div className="flex items-center justify-between border-b border-line px-5 py-3">
                    <h2 className="font-bold text-navy">Hasil {unit.label}</h2>
                    <button type="button" onClick={onClose} className="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100" aria-label="Tutup">
                        ✕
                    </button>
                </div>
                <div className="space-y-5 p-5 text-sm">
                    {unit.notPerformed ? (
                        <p className="rounded-xl bg-surface px-4 py-3">Tidak dilakukan pemeriksaan. {unit.notPerformed}</p>
                    ) : (
                        <>
                            {unit.labItems.length > 0 && (
                                <table className="w-full text-left">
                                    <thead>
                                        <tr className="border-b border-line text-xs text-slate-500 uppercase">
                                            <th className="px-2 py-2">Pemeriksaan</th>
                                            <th className="px-2 py-2">Hasil</th>
                                            <th className="px-2 py-2">Nilai rujukan</th>
                                            <th className="px-2 py-2">Satuan</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {unit.labItems.map((item, index) => (
                                            <Fragment key={`${item.name}-${index}`}>
                                            {(index === 0 || unit.labItems[index - 1].category !== item.category) && (
                                                <tr className="bg-sky-50">
                                                    <td colSpan={4} className="px-2 py-1 text-xs font-bold text-navy uppercase">
                                                        {item.category ?? 'Lainnya'}
                                                    </td>
                                                </tr>
                                            )}
                                            <tr>
                                                <td className="px-2 py-1.5">{item.name}</td>
                                                <td className={cn('px-2 py-1.5', item.flag && item.flag !== 'NORMAL' && 'font-semibold text-amber-700')}>{item.value}</td>
                                                <td className="px-2 py-1.5">{item.reference ?? '-'}</td>
                                                <td className="px-2 py-1.5">{item.unit ?? ''}</td>
                                            </tr>
                                            </Fragment>
                                        ))}
                                    </tbody>
                                </table>
                            )}

                            <dl className="grid gap-x-4 gap-y-2 sm:grid-cols-[160px_1fr]">
                                {rows
                                    .filter(([, value]) => value)
                                    .map(([label, value]) => (
                                        <div key={label} className="contents">
                                            <dt className="text-slate-500">{label}</dt>
                                            <dd className="whitespace-pre-line text-slate-800">{value}</dd>
                                        </div>
                                    ))}
                            </dl>

                            <AttachmentViewer attachments={unit.attachments} />
                        </>
                    )}
                </div>
            </div>
        </div>
    );
}
