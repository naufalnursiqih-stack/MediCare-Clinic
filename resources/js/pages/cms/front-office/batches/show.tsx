import { Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Check, LoaderCircle, Printer, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import { AutoBox, QueueNumber } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { workAreaLabel } from '@/lib/clinic';
import { cn, formatLongDate } from '@/lib/utils';

type Participant = {
    id: number;
    nik: string;
    name: string;
    gender: 'L' | 'P' | null;
    age: number | null;
    jobPosition: string | null;
    workArea: string | null;
    arrivedAt: string | null;
    queueNumber: string | null;
    visitId: string | null;
    packageName: string | null;
    isRegisteredPatient: boolean;
};

type BatchShowProps = {
    batch: {
        id: number;
        code: string;
        companyName: string;
        scheduledDate: string;
        mcuType: string;
        pic: string | null;
        total: number;
        arrived: number;
        status: string;
        isToday: boolean;
    };
    participants: Participant[];
};

/** Detail rombongan: daftar peserta dan check-in (Hadir → nomor antrean MCU dibuat). */
export default function BatchShow({ batch, participants }: BatchShowProps) {
    const { flash } = usePage();
    const [keyword, setKeyword] = useState('');
    const [checkingIn, setCheckingIn] = useState<number | null>(null);
    const [checkInError, setCheckInError] = useState('');

    const rows = useMemo(() => {
        const query = keyword.trim().toLowerCase();

        return participants.filter((participant) => !query || participant.name.toLowerCase().includes(query) || participant.nik.includes(query));
    }, [participants, keyword]);

    function checkIn(participant: Participant) {
        router.post(`/cms/front-office/rombongan/${batch.id}/peserta/${participant.id}/hadir`, {}, {
            preserveScroll: true,
            onStart: () => {
                setCheckingIn(participant.id);
                setCheckInError('');
            },
            onError: (errors) => setCheckInError(Object.values(errors)[0] ?? 'Check-in gagal. Silakan coba lagi.'),
            onFinish: () => setCheckingIn(null),
        });
    }

    return (
        <CmsLayout
            title={batch.companyName}
            description={`${batch.code} · ${formatLongDate(batch.scheduledDate)} · MCU ${batch.mcuType}${batch.pic ? ` · PIC ${batch.pic}` : ''}`}
            actions={
                <>
                    <Link href="/cms/front-office/rombongan" className={buttonClass.secondary}>
                        Kembali
                    </Link>
                    <button type="button" onClick={() => window.print()} className={buttonClass.secondary}>
                        <Printer size={16} />
                        Cetak daftar hadir
                    </button>
                </>
            }
        >
            {checkInError && (
                <div role="alert" className="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    {checkInError}
                </div>
            )}

            {flash.skippedRows && flash.skippedRows.length > 0 && (
                <div className="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                    <p className="flex items-center gap-2 font-semibold">
                        <AlertTriangle size={17} />
                        {flash.skippedRows.length} baris file dilewati — perbaiki lalu daftarkan manual saat peserta datang:
                    </p>
                    <ul className="mt-2 list-disc space-y-1 pl-6">
                        {flash.skippedRows.map((row) => (
                            <li key={row.row}>
                                Baris {row.row}: {row.name || '(tanpa nama)'} · NIK {row.nik || '-'} — {row.reason}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <div className="mb-4 grid grid-cols-3 gap-2 sm:mb-6 sm:gap-4">
                <AutoBox rows={[['Peserta', batch.total]]} />
                <AutoBox rows={[['Hadir', batch.arrived]]} />
                <AutoBox rows={[['Belum datang', batch.total - batch.arrived]]} />
            </div>

            <Panel>
                <div className="relative mb-4 max-w-sm">
                    <Search size={17} className="absolute top-1/2 left-4 -translate-y-1/2 text-muted-icon" />
                    <input value={keyword} onChange={(event) => setKeyword(event.target.value)} placeholder="Cari nama peserta / NIK" className={inputClass(undefined, 'pl-11')} />
                </div>

                {!batch.isToday && batch.status !== 'Selesai' && (
                    <p className="mb-4 rounded-lg bg-sky-50 px-4 py-2 text-sm text-sky-700">Check-in dibuka pada hari kedatangan ({formatLongDate(batch.scheduledDate)}).</p>
                )}

                <ul className="divide-y divide-slate-100">
                    {rows.map((participant) => {
                        const isArrived = participant.arrivedAt !== null;

                        return (
                            <li key={participant.id} className="flex flex-wrap items-center gap-4 py-3 text-sm">
                                <span className={cn('flex h-9 w-9 items-center justify-center rounded-full', isArrived ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-400')}>
                                    <Check size={16} />
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold text-navy">{participant.name}</p>
                                    <p className="text-xs text-slate-500">
                                        NIK {participant.nik} · {participant.age ?? '-'} th · {participant.gender ?? '-'} · {participant.jobPosition ?? '-'} · {workAreaLabel(participant.workArea)}
                                    </p>
                                    {isArrived && (
                                        <p className="text-xs text-slate-500">
                                            {participant.packageName}
                                            {!participant.isRegisteredPatient && <span className="ml-2 text-amber-600">· belum ada di master pasien</span>}
                                        </p>
                                    )}
                                </div>
                                {isArrived ? (
                                    <QueueNumber value={participant.queueNumber} />
                                ) : batch.status === 'Selesai' ? (
                                    <span className="text-xs text-slate-400">Tidak hadir</span>
                                ) : (
                                    <button type="button" disabled={!batch.isToday || checkingIn !== null} onClick={() => checkIn(participant)} className={cn(buttonClass.primary, 'print:hidden')}>
                                        {checkingIn === participant.id && <LoaderCircle size={15} className="animate-spin" />}
                                        Hadir
                                    </button>
                                )}
                            </li>
                        );
                    })}
                </ul>
            </Panel>
        </CmsLayout>
    );
}
