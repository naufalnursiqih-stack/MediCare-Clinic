import { Link } from '@inertiajs/react';
import { FileText, History, ImageIcon } from 'lucide-react';

import { QueueNumber } from '@/components/cms/clinic-ui';
import type { PatientIdentity } from '@/components/cms/identity-gate';
import { genderLabel, stationStatusLabels } from '@/lib/clinic';
import { cn, formatDateTime } from '@/lib/utils';
import type { StationStatus } from '@/types/clinic';
import type { StationAttachment, StationRevisionRow, UnitWorkItem } from '@/types/units';

const statusColors: Record<StationStatus, string> = {
    WAITING: 'bg-slate-100 text-slate-600',
    CALLED: 'bg-violet-50 text-violet-700',
    IN_PROGRESS: 'bg-amber-50 text-amber-700',
    SAMPLE_TAKEN: 'bg-teal-50 text-teal-700',
    AWAITING_READING: 'bg-sky-50 text-sky-700',
    DONE: 'bg-emerald-50 text-emerald-700',
    NOT_PERFORMED: 'bg-red-50 text-red-700',
};

export function StationStatusBadge({ status }: { status: StationStatus }) {
    return <span className={cn('inline-flex rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap', statusColors[status])}>{stationStatusLabels[status]}</span>;
}

/** Tab unit ("Semua" + tiap unit), berupa tautan dengan ?unit=. */
export function UnitTabs({ baseUrl, units, selected, count }: { baseUrl: string; units: { code: string; short: string }[]; selected: string | null; count: (code: string) => number }) {
    if (units.length < 2) return null;

    const tab = (code: string | null, label: string, total?: number) => (
        <Link
            key={code ?? 'all'}
            href={code ? `${baseUrl}?unit=${code}` : baseUrl}
            preserveScroll
            className={cn(
                'inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-sm font-semibold transition',
                selected === code ? 'border-primary bg-primary text-white' : 'border-line bg-white text-slate-600 hover:bg-slate-50',
            )}
        >
            {label}
            {total !== undefined && total > 0 && (
                <span className={cn('rounded-full px-1.5 text-[11px]', selected === code ? 'bg-white/20' : 'bg-primary-soft text-primary')}>{total}</span>
            )}
        </Link>
    );

    return (
        <div className="mb-5 flex flex-wrap gap-2">
            {tab(null, 'Semua unit')}
            {units.map((unit) => tab(unit.code, unit.short, count(unit.code)))}
        </div>
    );
}

/** Identitas pasien untuk konfirmasi sebelum unit memproses. */
export function unitIdentity(item: UnitWorkItem, photo?: string | null): PatientIdentity {
    return {
        name: item.visit.patientName,
        medicalRecordNumber: item.visit.medicalRecordNumber,
        nik: item.visit.nik ?? null,
        birthDate: item.visit.birthDate ?? null,
        age: item.visit.age,
        gender: item.visit.gender,
        companyName: item.visit.companyName,
        queueNumber: item.visit.queueNumber,
        photo,
    };
}

/** Identitas pasien di kepala halaman kerja unit. */
export function PatientStrip({ item }: { item: UnitWorkItem }) {
    const visit = item.visit;

    return (
        <div className="mb-4 rounded-xl border border-line bg-white p-3 shadow-sm sm:mb-6 sm:flex sm:items-center sm:gap-4 sm:rounded-2xl sm:p-4">
            <div className="flex min-w-0 flex-1 items-start gap-3">
                <QueueNumber value={visit.queueNumber} />
                <div className="min-w-0 flex-1">
                    <p className="font-bold leading-tight break-words text-navy sm:text-lg">{visit.patientName ?? '-'}</p>
                    <p className="mt-0.5 text-xs text-slate-500">
                        {[
                            visit.medicalRecordNumber ?? 'No. RM -',
                            genderLabel(visit.gender),
                            visit.age !== null ? `${visit.age} tahun` : null,
                            visit.companyName ?? 'Umum',
                            visit.jobPosition,
                        ]
                            .filter((part) => part && part !== '-')
                            .join(' · ')}
                    </p>
                </div>
            </div>
            <div className="mt-3 flex items-center justify-between gap-3 border-t border-slate-100 pt-3 sm:mt-0 sm:border-0 sm:pt-0">
                <div className="min-w-0 text-xs sm:text-right">
                    <p className="font-semibold text-navy">
                        {item.label}
                        {item.documentNumber && <span className="ml-2 font-mono text-xs text-slate-500">{item.documentNumber}</span>}
                    </p>
                    <p className="truncate text-slate-500">{visit.packageName ?? '-'}</p>
                </div>
                <StationStatusBadge status={item.status} />
            </div>
        </div>
    );
}

export function formatFileSize(bytes: number): string {
    return bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** Penampil file hasil: foto tampil langsung, PDF dibuka di bingkai. */
export function AttachmentViewer({ attachments }: { attachments: StationAttachment[] }) {
    if (attachments.length === 0) {
        return <p className="rounded-xl border border-dashed border-line p-6 text-center text-sm text-slate-500">Belum ada file hasil.</p>;
    }

    return (
        <div className="space-y-4">
            {attachments.map((attachment) => (
                <figure key={attachment.id} className="overflow-hidden rounded-xl border border-line">
                    {attachment.isImage ? (
                        <a href={attachment.url} target="_blank" rel="noreferrer">
                            <img src={attachment.url} alt={attachment.fileName} className="max-h-[70vh] w-full bg-slate-50 object-contain" />
                        </a>
                    ) : (
                        <iframe src={attachment.url} title={attachment.fileName} className="h-[70vh] w-full bg-slate-50" />
                    )}
                    <figcaption className="flex items-center gap-2 border-t border-line px-3 py-2 text-xs text-slate-500">
                        {attachment.isImage ? <ImageIcon size={14} /> : <FileText size={14} />}
                        <a href={attachment.url} target="_blank" rel="noreferrer" className="truncate font-semibold text-primary hover:underline">
                            {attachment.fileName}
                        </a>
                        <span className="ml-auto shrink-0">{formatFileSize(attachment.size)}</span>
                    </figcaption>
                </figure>
            ))}
        </div>
    );
}

/** Perkecil foto besar sebelum diunggah (JPEG, sisi terpanjang 2000 px). PDF dikirim apa adanya. */
export async function shrinkImage(file: File, maxSide = 2000): Promise<File> {
    if (!file.type.startsWith('image/') || file.size < 1024 * 1024) return file;

    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d')?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);

    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));

    return blob ? new File([blob], file.name.replace(/\.\w+$/, '.jpg'), { type: 'image/jpeg' }) : file;
}

/** Riwayat revisi hasil: siapa, kapan, alasan, dan hasil sebelum direvisi. */
export function RevisionHistory({ revisions }: { revisions: StationRevisionRow[] }) {
    if (revisions.length === 0) return null;

    return (
        <section className="mt-6 rounded-2xl border border-line bg-white p-4 sm:p-5">
            <h2 className="mb-3 flex items-center gap-2 text-sm font-bold text-navy">
                <History size={16} />
                Riwayat revisi ({revisions.length})
            </h2>
            <ul className="space-y-3 text-sm">
                {revisions.map((revision) => (
                    <li key={revision.id} className="border-l-2 border-amber-300 pl-3">
                        <p className="font-semibold text-navy">
                            {revision.station ? `${revision.station} · ` : ''}
                            {revision.reason}
                        </p>
                        <p className="text-xs text-slate-500">
                            {revision.role === 'DOCTOR' ? 'Dokter' : 'Nakes'} {revision.revisedBy ?? '-'} · {formatDateTime(revision.revisedAt)}
                        </p>
                        {revision.previousResult && <p className="mt-1 text-xs text-slate-500">Sebelumnya: {revision.previousResult}</p>}
                    </li>
                ))}
            </ul>
        </section>
    );
}
