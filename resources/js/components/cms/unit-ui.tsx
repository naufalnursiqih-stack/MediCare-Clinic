import { Link } from '@inertiajs/react';
import { FileText, ImageIcon } from 'lucide-react';

import { QueueNumber } from '@/components/cms/clinic-ui';
import { genderLabel, stationStatusLabels } from '@/lib/clinic';
import { cn } from '@/lib/utils';
import type { StationStatus } from '@/types/clinic';
import type { StationAttachment, UnitWorkItem } from '@/types/units';

const statusColors: Record<StationStatus, string> = {
    WAITING: 'bg-slate-100 text-slate-600',
    IN_PROGRESS: 'bg-amber-50 text-amber-700',
    AWAITING_READING: 'bg-sky-50 text-sky-700',
    DONE: 'bg-emerald-50 text-emerald-700',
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
                    <p className="font-semibold text-navy">{item.label}</p>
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
