import { Head, Link, router, usePoll } from '@inertiajs/react';
import { BellRing, Check, CheckCircle2, ClipboardCheck, Clock3, Info, MapPin, QrCode, Ticket, type LucideIcon } from 'lucide-react';
import { useEffect, useRef } from 'react';

import PortalFooter from '@/components/portal-footer';
import PatientLayout from '@/layouts/patient-layout';
import { cn, formatLongDate } from '@/lib/utils';

/** Status & tahapan langkah pasien diperbarui otomatis selama halaman antrean dibuka. */
const REFRESH_INTERVAL_MS = 5000;

type NextStep = {
    icon: LucideIcon;
    title: string;
    description: string;
};

/** Peserta MCU rombongan: nomor antrean diberikan saat tiba (pindai QR kedatangan). */
const arrivalStep: NextStep = {
    icon: MapPin,
    title: 'Pindai QR kedatangan',
    description: 'Setiba di klinik, pindai QR di meja registrasi lalu tekan "Saya sudah tiba di klinik" untuk mendapat nomor antrean.',
};

/** Pasien perorangan: nomor antrean sudah diberikan setelah persetujuan. */
const queueNumberStep: NextStep = {
    icon: MapPin,
    title: 'Tunjukkan nomor antrean',
    description: 'Datang ke meja Front Office dan tunjukkan nomor antrean di atas kepada petugas.',
};

const commonNextSteps: NextStep[] = [
    {
        icon: ClipboardCheck,
        title: 'Verifikasi data',
        description: 'Petugas akan memeriksa identitas, kelengkapan pendaftaran, dan data pemeriksaan Anda.',
    },
    {
        icon: Clock3,
        title: 'Menunggu arahan petugas',
        description:
            'Setelah proses registrasi selesai, petugas akan memberikan informasi mengenai tahapan pemeriksaan berikutnya.',
    },
];

type VisitStage = 'CONSENT_QUESTION' | 'WAITING_REGISTRATION' | 'WAITING' | 'IN_PROGRESS' | 'DONE' | 'CANCELLED' | 'EXPIRED';

/** Teks status untuk pasien; selain menunggu registrasi, pasien sudah ditangani klinik. */
const stageInfo: Record<VisitStage, { label: string; note: string }> = {
    CONSENT_QUESTION: {
        label: 'Perlu penjelasan persetujuan',
        note: 'Silakan menuju meja Front Office. Petugas akan menjelaskan dokumen persetujuan; nomor antrean diberikan setelah persetujuan ditandatangani.',
    },
    WAITING_REGISTRATION: { label: 'Menunggu proses registrasi', note: '' },
    CANCELLED: { label: 'Kunjungan dibatalkan', note: 'Kunjungan ini sudah dibatalkan. Silakan daftar kembali bila ingin berkunjung.' },
    EXPIRED: {
        label: 'Kunjungan kedaluwarsa',
        note: 'Kunjungan ini tidak diproses Front Office pada tanggalnya. Silakan daftar kembali untuk hari ini.',
    },
    WAITING: {
        label: 'Sudah terdaftar · menunggu dipanggil',
        note: 'Pendaftaran Anda sudah selesai. Ikuti urutan stasiun pemeriksaan pada slip antrean dari petugas.',
    },
    IN_PROGRESS: {
        label: 'Sedang menjalani pemeriksaan',
        note: 'Lanjutkan ke stasiun pemeriksaan berikutnya sesuai slip antrean dan arahan petugas.',
    },
    DONE: {
        label: 'Pemeriksaan selesai',
        note: 'Seluruh pemeriksaan hari ini sudah selesai. Hasil akan disampaikan oleh klinik.',
    },
};

/** Pelayanan Umum tidak memakai stasiun MCU: pasien menunggu dipanggil dokter Poli Umum. */
const generalStageInfo: Record<VisitStage, { label: string; note: string }> = {
    ...stageInfo,
    WAITING: {
        label: 'Sudah terdaftar · menunggu dipanggil dokter',
        note: 'Pendaftaran Anda sudah selesai. Silakan menunggu di ruang tunggu Poli Umum sampai nomor antrean Anda dipanggil.',
    },
    IN_PROGRESS: {
        label: 'Sedang diperiksa dokter',
        note: 'Anda sedang diperiksa dokter Poli Umum.',
    },
    DONE: {
        label: 'Pemeriksaan selesai',
        note: 'Pemeriksaan dokter sudah selesai. Silakan menyelesaikan pembayaran dan mengambil obat (bila ada) di Front Office.',
    },
};

type QueueProps = {
    visitId: string;
    purpose: 'MCU' | 'GENERAL';
    /** Nomor antrean, contoh: M-001 (MCU) atau U-001 (Umum). */
    queueNumber: string | null;
    visitDate: string;
    status: VisitStage;
    steps: JourneyStep[];
    arrival: { arrivedAt: string | null; needed: boolean; scanned: boolean };
    finished?: boolean;
    /** Panggilan unit yang sedang aktif untuk pasien ini. */
    call: { stationId: number; unit: string; calledAt: string } | null;
};

type JourneyStep = {
    key: string;
    label: string;
    hint: string;
    state: 'done' | 'current' | 'upcoming';
};

export default function Queue({ visitId, purpose, queueNumber, visitDate, status, steps, arrival, call, finished = false }: QueueProps) {
    usePoll(REFRESH_INTERVAL_MS, { only: ['status', 'queueNumber', 'steps', 'arrival', 'call', 'finished'] });
    useCallAlert(call);

    const serviceName = purpose === 'MCU' ? 'Medical Check Up' : 'Pelayanan Umum';
    const stages = purpose === 'GENERAL' ? generalStageInfo : stageInfo;
    const stage = stages[status] ?? stages.WAITING_REGISTRATION;
    const isWaitingRegistration = status === 'WAITING_REGISTRATION';
    const isClosed = status === 'CANCELLED' || status === 'EXPIRED';
    // Pasien bisa membatalkan selama Front Office belum submit.
    const canCancel = status === 'WAITING_REGISTRATION' || status === 'CONSENT_QUESTION';

    function cancelVisit() {
        if (window.confirm('Batalkan kunjungan ini?')) {
            router.post('/kunjungan/batal', { visitId });
        }
    }

    if (finished) {
        return <FinishedVisit serviceName={serviceName} visitDate={visitDate} />;
    }

    return (
        <PatientLayout className="bg-surface-alt px-5 py-8 sm:px-8 sm:py-12">
            <Head title="Antrian" />

            <div className="mx-auto max-w-3xl">
                {/* Status pendaftaran */}
                <div className="mb-7 text-center">
                    <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-blue-50">
                        <CheckCircle2 size={34} className="text-royal" />
                    </div>
                    <p className="text-xs font-semibold tracking-[0.18em] text-sky uppercase">Tahap Pendaftaran</p>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight text-ink sm:text-3xl">
                        Anda Berada di Halaman Antrian
                    </h1>
                    <p className="mx-auto mt-3 max-w-lg text-sm leading-6 text-slate-500">
                        Silakan menunggu dan ikuti arahan petugas klinik untuk melanjutkan proses pendaftaran Anda.
                    </p>
                </div>

                {call && (
                    <div role="alert" className="mb-5 flex items-center gap-3 rounded-2xl bg-violet-600 px-5 py-4 text-white shadow-lg">
                        <BellRing size={28} className="shrink-0 animate-bounce" />
                        <div>
                            <p className="text-xs font-semibold tracking-widest text-violet-100 uppercase">Anda dipanggil</p>
                            <p className="text-xl font-bold">Silakan menuju {call.unit}</p>
                        </div>
                    </div>
                )}

                {arrival.needed && (
                    <div className="mb-5 rounded-2xl border border-sky/30 bg-white p-5 text-center shadow-sm">
                        {arrival.scanned ? (
                            <>
                                <p className="text-sm text-slate-600">Anda sudah berada di klinik? Tekan tombol di bawah untuk mendapatkan nomor antrean.</p>
                                <button
                                    type="button"
                                    onClick={() => router.post('/tiba', { visitId })}
                                    className="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-royal px-5 py-4 text-base font-bold text-white sm:w-auto"
                                >
                                    <MapPin size={20} />
                                    Saya sudah tiba di klinik
                                </button>
                            </>
                        ) : (
                            <div className="flex items-start gap-3 text-left">
                                <QrCode size={28} className="shrink-0 text-royal" />
                                <p className="text-sm leading-6 text-slate-600">
                                    Setiba di klinik, <b>pindai QR kedatangan</b> di meja registrasi dengan kamera HP Anda. Tombol <b>Saya sudah tiba di klinik</b> akan muncul dan nomor antrean diberikan sesuai urutan kedatangan.
                                </p>
                            </div>
                        )}
                    </div>
                )}

                {/* Kartu antrian */}
                <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div className="bg-ink px-5 py-5 text-center sm:px-8">
                        <div className="mb-2 flex items-center justify-center gap-2 text-blue-100">
                            <Ticket size={19} />
                            <span className="text-xs font-semibold tracking-widest uppercase">Nomor Antrian</span>
                        </div>
                        <h2 className="text-4xl font-bold tracking-wider text-white sm:text-5xl">
                            {queueNumber ?? (arrival.needed ? 'Belum Tiba' : 'Menunggu Nomor Antrian')}
                        </h2>
                        <p className="mt-2 text-sm text-blue-100">
                            {serviceName} · {formatLongDate(visitDate)}
                        </p>
                    </div>

                    <div className="p-5 sm:p-8">
                        <JourneySteps steps={steps} />

                        <div className="mt-6 rounded-xl border border-slate-200 p-4">
                            <p className="text-xs font-medium text-slate-500">ID Kunjungan</p>
                            <p className="mt-1 text-sm font-bold break-all text-ink">
                                {visitId}
                            </p>
                        </div>

                        {(status === 'CONSENT_QUESTION' || isClosed) && (
                            <p className="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900">{stage.label}</p>
                        )}

                        {!isWaitingRegistration && (
                            <div className="mt-6 flex items-start gap-3 rounded-xl bg-blue-50/80 p-4">
                                <Info size={19} className="mt-0.5 shrink-0 text-sky" />
                                <p className="text-sm leading-6 text-slate-600">{stage.note}</p>
                            </div>
                        )}

                        <div className={isWaitingRegistration ? 'mt-7' : 'hidden'}>
                            <h3 className="text-base font-bold text-ink">Langkah selanjutnya</h3>

                            <div className="mt-4 space-y-5">
                                {[arrival.needed ? arrivalStep : queueNumberStep, ...commonNextSteps].map(({ icon: Icon, title, description }) => (
                                    <div key={title} className="flex items-start gap-4">
                                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-royal">
                                            <Icon size={20} />
                                        </div>
                                        <div>
                                            <p className="text-sm font-semibold text-slate-800">{title}</p>
                                            <p className="mt-1 text-sm leading-5 text-slate-500">{description}</p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="mt-6 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                            {isClosed ? (
                                <Link href="/tujuan" className="inline-flex items-center justify-center rounded-xl bg-ink px-5 py-3 text-sm font-semibold text-white">
                                    Daftar untuk hari ini
                                </Link>
                            ) : (
                                <Link href="/tujuan?baru=1" className="inline-flex items-center justify-center rounded-xl border border-slate-200 px-5 py-3 text-sm font-semibold text-slate-600">
                                    Buat kunjungan lain hari ini
                                </Link>
                            )}
                            {canCancel && (
                                <button type="button" onClick={cancelVisit} className="inline-flex items-center justify-center rounded-xl border border-red-200 px-5 py-3 text-sm font-semibold text-red-700">
                                    Batalkan kunjungan
                                </button>
                            )}
                        </div>

                        <div className="mt-7 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
                            <Info size={19} className="mt-0.5 shrink-0 text-amber-700" />
                            <p className="text-xs leading-5 text-amber-800">
                                Mohon tetap berada di area klinik dan ikuti arahan petugas. Jangan meninggalkan area
                                pelayanan sebelum mendapatkan informasi lebih lanjut.
                            </p>
                        </div>
                    </div>
                </section>

                <PortalFooter />
            </div>
        </PatientLayout>
    );
}

/** Semua stasiun sudah dijalani: antrean tidak ditampilkan lagi. */
function FinishedVisit({ serviceName, visitDate }: { serviceName: string; visitDate: string }) {
    return (
        <PatientLayout className="bg-surface-alt px-5 py-8 sm:px-8 sm:py-12">
            <Head title="Pemeriksaan selesai" />

            <div className="mx-auto max-w-3xl">
                <section className="rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
                    <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-emerald-50">
                        <Check size={34} className="text-emerald-600" />
                    </div>
                    <p className="text-xs font-semibold tracking-[0.18em] text-emerald-700 uppercase">
                        {serviceName} · {formatLongDate(visitDate)}
                    </p>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight text-ink sm:text-3xl">Semua pemeriksaan sudah selesai</h1>
                    <p className="mx-auto mt-3 max-w-lg text-sm leading-6 text-slate-500">
                        Terima kasih telah mengikuti pemeriksaan. Hasil pemeriksaan akan disampaikan oleh klinik. Silakan ikuti arahan petugas sebelum meninggalkan klinik.
                    </p>
                    <Link href="/tujuan?baru=1" className="mt-6 inline-flex items-center justify-center rounded-xl border border-slate-200 px-5 py-3 text-sm font-semibold text-slate-600">
                        Buat kunjungan lain hari ini
                    </Link>
                </section>

                <PortalFooter />
            </div>
        </PatientLayout>
    );
}

/** Getar & bunyi singkat di HP pasien setiap ada panggilan baru. */
function useCallAlert(call: QueueProps['call']) {
    const lastAlerted = useRef<string | null>(null);

    useEffect(() => {
        const key = call ? `${call.stationId}-${call.calledAt}` : null;

        if (!key || key === lastAlerted.current) return;
        lastAlerted.current = key;

        try {
            navigator.vibrate?.([400, 200, 400, 200, 400]);
            const AudioCtx = window.AudioContext ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;

            if (AudioCtx) {
                const context = new AudioCtx();
                [0, 0.35].forEach((offset) => {
                    const oscillator = context.createOscillator();
                    const gain = context.createGain();
                    oscillator.frequency.value = 880;
                    gain.gain.setValueAtTime(0.25, context.currentTime + offset);
                    gain.gain.exponentialRampToValueAtTime(0.001, context.currentTime + offset + 0.3);
                    oscillator.connect(gain).connect(context.destination);
                    oscillator.start(context.currentTime + offset);
                    oscillator.stop(context.currentTime + offset + 0.3);
                });
            }
        } catch {
            // Browser menolak getar/suara tanpa interaksi pengguna: banner tetap tampil.
        }
    }, [call]);
}

/**
 * Daftar centang pemeriksaan pasien. Tanpa nomor/garis urutan: pasien bisa diarahkan
 * ke ruangan mana saja yang sedang kosong.
 */
function JourneySteps({ steps }: { steps: JourneyStep[] }) {
    const doneCount = steps.filter((step) => step.state === 'done').length;

    return (
        <div className="rounded-xl border border-slate-200 p-4 sm:p-5">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-base font-bold text-ink">Tahapan Pemeriksaan</h3>
                <span className="flex items-center gap-1.5 text-xs text-slate-400">
                    <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500" />
                    {doneCount} dari {steps.length} selesai · diperbarui otomatis
                </span>
            </div>

            <ul className="divide-y divide-slate-100">
                {steps.map((step) => (
                    <li key={step.key} className="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                        <span
                            className={cn(
                                'flex h-6 w-6 shrink-0 items-center justify-center rounded-full',
                                step.state === 'done' && 'bg-emerald-500 text-white',
                                step.state === 'current' && 'bg-blue-50 ring-2 ring-sky',
                                step.state === 'upcoming' && 'border-2 border-slate-200 bg-white',
                            )}
                        >
                            {step.state === 'done' && <Check size={14} strokeWidth={3} />}
                            {step.state === 'current' && <span className="h-2 w-2 animate-pulse rounded-full bg-sky" />}
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className={cn('text-sm font-semibold', step.state === 'upcoming' ? 'text-slate-500' : 'text-ink')}>{step.label}</p>
                            {step.hint && <p className="mt-0.5 text-xs text-slate-400">{step.hint}</p>}
                        </div>
                        {step.state === 'current' && (
                            <span className="shrink-0 rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-sky">Sedang berjalan</span>
                        )}
                        {step.state === 'done' && <span className="shrink-0 text-xs font-semibold text-emerald-600">Selesai</span>}
                    </li>
                ))}
            </ul>
        </div>
    );
}
