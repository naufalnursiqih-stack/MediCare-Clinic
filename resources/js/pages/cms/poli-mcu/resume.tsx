import { Link, useForm } from '@inertiajs/react';
import { CheckCircle2, FileText, LoaderCircle } from 'lucide-react';
import type { FormEvent } from 'react';

import { AutoBox, EmptyState, FitBadge, FlagBadge, PillToggleList, QueueNumber, Segmented } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { genderLabel, workAreaLabel } from '@/lib/clinic';
import { cn, formatLongDate, localDate } from '@/lib/utils';
import type { FitStatus, Option, ResultFlag, Visit } from '@/types/clinic';

type ResumeDetail = Visit & {
    isComplete: boolean;
    examination: { bmi: number | null; bloodPressure: string | null; exposures: string[]; smoking: string | null; physicalFindings: Record<string, string> } | null;
    suggestion: {
        decision: FitStatus;
        decisionLabel: string;
        findings: { station: string; label: string; result: string | null; flag: ResultFlag }[];
        notes: string;
        followUpPoli: string | null;
        restrictions: string[];
    };
    decided: { decision: FitStatus; restrictions: string[]; notes: string | null; followUpPoli: string | null } | null;
};

type ResumeProps = {
    ready: (Visit & { suggestion: FitStatus })[];
    decidedToday: Visit[];
    visit: ResumeDetail | null;
    fitStatuses: Option[];
    restrictionOptions: string[];
    followUpPolis: string[];
};

/** Resume & Fit to Work: hasil semua stasiun terkumpul, sistem memberi usulan, keputusan akhir di dokter. */
export default function Resume({ ready, decidedToday, visit, fitStatuses, restrictionOptions, followUpPolis }: ResumeProps) {
    return (
        <CmsLayout title="Resume & Fit to Work" description="Hasil tiap stasiun terkumpul otomatis. Sistem memberi usulan — keputusan akhir tetap di dokter.">
            <div className="grid gap-4 sm:gap-6 xl:grid-cols-[320px_1fr]">
                <div className="space-y-6">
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

                    <Panel title="Sudah ditetapkan hari ini">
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
                    <ResumeDetailPanel key={visit.id} visit={visit} fitStatuses={fitStatuses} restrictionOptions={restrictionOptions} followUpPolis={followUpPolis} />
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

function ResumeDetailPanel({ visit, fitStatuses, restrictionOptions, followUpPolis }: { visit: ResumeDetail; fitStatuses: Option[]; restrictionOptions: string[]; followUpPolis: string[] }) {
    const form = useForm({
        decision: visit.decided?.decision ?? visit.suggestion.decision,
        restrictions: visit.decided?.restrictions ?? visit.suggestion.restrictions,
        notes: visit.decided?.notes ?? visit.suggestion.notes,
        follow_up_poli: visit.decided?.followUpPoli ?? visit.suggestion.followUpPoli ?? '',
    });

    const validDays = form.data.decision === 'TEMPORARY_UNFIT' ? 30 : 365;
    const validUntil = localDate(validDays);
    const followUpDate = localDate(7);

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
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

            <Panel title="Hasil pemeriksaan">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="border-b border-line text-xs text-slate-500 uppercase">
                                <th className="px-2 py-2">Stasiun</th>
                                <th className="px-2 py-2">Hasil</th>
                                <th className="px-2 py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {(visit.stations ?? []).map((station) => (
                                <tr key={station.id} className={cn(station.flag && station.flag !== 'NORMAL' && 'bg-amber-50/40')}>
                                    <td className="px-2 py-2">
                                        <p className="font-semibold text-navy">{station.label}</p>
                                        <p className="text-xs text-slate-500">{station.unit}</p>
                                    </td>
                                    <td className="px-2 py-2">{station.status === 'DONE' ? station.result : <span className="text-slate-400">Belum diperiksa</span>}</td>
                                    <td className="px-2 py-2">
                                        <FlagBadge flag={station.status === 'DONE' ? station.flag : null} />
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

            <form onSubmit={handleSubmit}>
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
                                ['Berlaku sampai', `${formatLongDate(validUntil)}${form.data.decision === 'TEMPORARY_UNFIT' ? ' (evaluasi ulang)' : ''}`],
                                ['Jadwal kontrol', form.data.follow_up_poli ? `${form.data.follow_up_poli} · ${formatLongDate(followUpDate)}` : 'Tidak perlu'],
                                ['Pengingat WA', form.data.follow_up_poli ? 'Muncul di beranda Front Office H-1' : '-'],
                            ]}
                        />

                        <div className="flex flex-wrap justify-end gap-3 border-t border-line pt-4">
                            {visit.fitToWork && (
                                <Link href={`/cms/poli-mcu/sertifikat/${visit.id}`} className={buttonClass.secondary}>
                                    <FileText size={16} />
                                    Lihat sertifikat
                                </Link>
                            )}
                            <button type="submit" disabled={form.processing || !visit.isComplete} className={buttonClass.primary}>
                                {form.processing ? <LoaderCircle size={16} className="animate-spin" /> : <CheckCircle2 size={16} />}
                                {visit.fitToWork ? 'Perbarui keputusan' : 'Tetapkan & terbitkan sertifikat'}
                            </button>
                        </div>
                    </div>
                </Panel>
            </form>
        </div>
    );
}
