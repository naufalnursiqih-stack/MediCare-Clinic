import { Head, usePoll } from '@inertiajs/react';
import { Activity, CheckCircle2, ClipboardCheck, Clock3, Info, MapPin, Ticket, type LucideIcon } from 'lucide-react';

import { AnthropometrySummary } from '@/components/cms/anthropometry';
import PortalFooter from '@/components/portal-footer';
import PatientLayout from '@/layouts/patient-layout';
import { formatLongDate } from '@/lib/utils';
import type { Measurements } from '@/types/clinic';

/** Antropometri & status diperbarui otomatis selama pasien membuka halaman antrean. */
const REFRESH_INTERVAL_MS = 5000;

type NextStep = {
    icon: LucideIcon;
    title: string;
    description: string;
};

const nextSteps: NextStep[] = [
    {
        icon: MapPin,
        title: 'Menuju meja registrasi',
        description: 'Silakan menuju meja registrasi klinik dan tunjukkan informasi kunjungan Anda kepada petugas.',
    },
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

type VisitStage = 'WAITING_REGISTRATION' | 'WAITING' | 'IN_PROGRESS' | 'DONE';

/** Teks status untuk pasien; selain menunggu registrasi, pasien sudah ditangani klinik. */
const stageInfo: Record<VisitStage, { label: string; note: string }> = {
    WAITING_REGISTRATION: { label: 'Menunggu proses registrasi', note: '' },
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
    gender: string | null;
    measurements: Measurements | null;
    measuredAt: string | null;
};

export default function Queue({ visitId, purpose, queueNumber, visitDate, status, gender, measurements, measuredAt }: QueueProps) {
    usePoll(REFRESH_INTERVAL_MS, { only: ['status', 'queueNumber', 'measurements', 'measuredAt'] });

    const serviceName = purpose === 'MCU' ? 'Medical Check Up' : 'Pelayanan Umum';
    const stages = purpose === 'GENERAL' ? generalStageInfo : stageInfo;
    const stage = stages[status] ?? stages.WAITING_REGISTRATION;
    const isWaitingRegistration = status === 'WAITING_REGISTRATION';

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

                {/* Kartu antrian */}
                <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div className="bg-ink px-5 py-5 text-center sm:px-8">
                        <div className="mb-2 flex items-center justify-center gap-2 text-blue-100">
                            <Ticket size={19} />
                            <span className="text-xs font-semibold tracking-widest uppercase">Nomor Antrian</span>
                        </div>
                        <h2 className="text-4xl font-bold tracking-wider text-white sm:text-5xl">
                            {queueNumber ?? 'Menunggu Nomor Antrian'}
                        </h2>
                        <p className="mt-2 text-sm text-blue-100">
                            {serviceName} · {formatLongDate(visitDate)}
                        </p>
                    </div>

                    <div className="p-5 sm:p-8">
                        <div className="flex items-center justify-center gap-2 rounded-xl border border-blue-100 bg-blue-50 px-4 py-3">
                            <span className="relative flex h-2.5 w-2.5">
                                <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue-400 opacity-50" />
                                <span className="relative inline-flex h-2.5 w-2.5 rounded-full bg-sky" />
                            </span>
                            <span className="text-sm font-semibold text-ink">{stage.label}</span>
                        </div>

                        <div className="mt-6 rounded-xl border border-slate-200 p-4">
                            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <h3 className="flex items-center gap-2 text-base font-bold text-ink">
                                    <Activity size={18} className="text-royal" />
                                    Antropometri
                                </h3>
                                <span className="flex items-center gap-1.5 text-xs text-slate-400">
                                    <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500" />
                                    Diperbarui otomatis
                                    {measuredAt && ` · diukur ${new Date(measuredAt).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}`}
                                </span>
                            </div>
                            <AnthropometrySummary
                                data={measurements}
                                gender={gender}
                                emptyMessage="Belum diukur. Tinggi badan, berat badan, dan tekanan darah akan tampil di sini setelah diukur petugas Front Office."
                            />
                        </div>

                        <div className="mt-6 rounded-xl border border-slate-200 p-4">
                            <p className="text-xs font-medium text-slate-500">ID Kunjungan</p>
                            <p className="mt-1 text-sm font-bold break-all text-ink">
                                {visitId}
                            </p>
                        </div>

                        {!isWaitingRegistration && (
                            <div className="mt-6 flex items-start gap-3 rounded-xl bg-blue-50/80 p-4">
                                <Info size={19} className="mt-0.5 shrink-0 text-sky" />
                                <p className="text-sm leading-6 text-slate-600">{stage.note}</p>
                            </div>
                        )}

                        <div className={isWaitingRegistration ? 'mt-7' : 'hidden'}>
                            <h3 className="text-base font-bold text-ink">Langkah selanjutnya</h3>

                            <div className="mt-4 space-y-5">
                                {nextSteps.map(({ icon: Icon, title, description }) => (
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
