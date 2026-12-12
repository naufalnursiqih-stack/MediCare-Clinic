import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, Camera, CheckCircle2, ChevronRight, ClipboardPlus, Clock, Info, UserRoundPlus, type LucideIcon } from 'lucide-react';
import { useState } from 'react';

import CameraCapture from '@/components/camera-capture';
import PatientLayout from '@/layouts/patient-layout';
import { cn, formatLongDate } from '@/lib/utils';

type PurposeOption = {
    value: 'MCU' | 'GENERAL';
    title: string;
    description: string;
    actionLabel: string;
    hint: string;
    icon: LucideIcon;
    /** Layanan yang belum dibuka di klinik tetap ditampilkan, tetapi tidak bisa dipilih. */
    isAvailable: boolean;
};

const purposeOptions: PurposeOption[] = [
    {
        value: 'MCU',
        title: 'Medical Check Up (MCU)',
        description: 'Pemeriksaan kesehatan menyeluruh untuk kebutuhan MCU.',
        actionLabel: 'Pilih layanan MCU',
        hint: 'Pemeriksaan kesehatan',
        icon: ClipboardPlus,
        isAvailable: true,
    },
    {
        value: 'GENERAL',
        title: 'Pelayanan Umum',
        description: 'Konsultasi dengan dokter dan pemeriksaan kesehatan umum.',
        actionLabel: 'Pilih Pelayanan Umum',
        hint: 'Konsultasi dokter',
        icon: UserRoundPlus,
        isAvailable: true,
    },
];

type VisitStartProps = {
    /** Foto wajah tersimpan (data URL), bila ada. */
    photo: string | null;
    /** Foto diambil ulang setiap kunjungan; pilihan tujuan terbuka setelah berfoto hari ini. */
    photoTakenToday: boolean;
    /** Kunjungan aktif hari ini (saat membuat kunjungan kedua dengan tujuan lain). */
    openVisit?: { id: string; purpose: 'MCU' | 'GENERAL' } | null;
    /** Kunjungan sebelumnya yang kedaluwarsa karena tidak diproses Front Office. */
    expiredVisit?: { date: string; purpose: 'MCU' | 'GENERAL' } | null;
};

/**
 * Langkah 1: foto wajah dari kamera. Langkah 2: pilih tujuan kunjungan (MCU atau Pelayanan Umum).
 * Server membuat kunjungan sesuai tujuan (antrean M- / U-) lalu mengarahkan ke halaman persetujuan.
 */
export default function VisitStartPage({ photo, photoTakenToday, openVisit = null, expiredVisit = null }: VisitStartProps) {
    const [processingPurpose, setProcessingPurpose] = useState<PurposeOption['value'] | null>(null);
    const isProcessing = processingPurpose !== null;
    const [errorMessage, setErrorMessage] = useState('');
    const [isSavingPhoto, setIsSavingPhoto] = useState(false);
    const [photoError, setPhotoError] = useState<string>();
    /** Perangkat tanpa kamera: pasien boleh lanjut, foto diambil petugas Front Office. */
    const [skipPhoto, setSkipPhoto] = useState(false);
    const canChoosePurpose = photoTakenToday || skipPhoto;

    function savePhoto(dataUrl: string) {
        router.post(
            '/tujuan/foto',
            { photo: dataUrl },
            {
                preserveScroll: true,
                onStart: () => setIsSavingPhoto(true),
                onError: (errors) => setPhotoError(errors.photo ?? 'Foto gagal disimpan.'),
                onSuccess: () => {
                    setPhotoError(undefined);
                    setSkipPhoto(false);
                },
                onFinish: () => setIsSavingPhoto(false),
            },
        );
    }

    function startVisit(purpose: PurposeOption['value']) {
        router.post(
            '/tujuan',
            { purpose, skip_photo: skipPhoto && !photoTakenToday },
            {
                onStart: () => {
                    setProcessingPurpose(purpose);
                    setErrorMessage('');
                },
                onError: (errors) => setErrorMessage(errors.photo ?? errors.purpose ?? 'Kunjungan gagal dibuat. Silakan coba kembali.'),
                onNetworkError: () => setErrorMessage('Tidak dapat menghubungi server. Silakan coba kembali.'),
                onFinish: () => setProcessingPurpose(null),
            },
        );
    }

    return (
        <PatientLayout className="flex items-start justify-center bg-surface-alt px-5 pt-10 pb-8 sm:px-8 sm:pt-12">
            <Head title="Tujuan Kunjungan" />

            <div className="w-full max-w-2xl">
                <div className="mb-5 text-center">
                    <div className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-royal">
                        <Clock size={24} strokeWidth={1.7} />
                    </div>
                    <p className="mb-1 text-[11px] font-semibold tracking-[0.2em] text-sky uppercase">Patient Portal</p>
                    <h1 className="text-2xl font-bold tracking-tight text-ink sm:text-3xl">Tujuan Kunjungan</h1>
                    <p className="mt-2 text-sm text-slate-500">Ambil foto wajah, lalu pilih layanan kesehatan yang ingin Anda gunakan.</p>
                </div>

                {expiredVisit && !openVisit && (
                    <p className="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        Kunjungan {expiredVisit.purpose === 'MCU' ? 'Medical Check Up' : 'Pelayanan Umum'} Anda tanggal {formatLongDate(expiredVisit.date)} sudah
                        kedaluwarsa karena belum diproses Front Office. Pilih tujuan di bawah untuk mendaftar hari ini.
                    </p>
                )}
                {openVisit && (
                    <p className="mb-5 rounded-xl border border-blue-100 bg-blue-50 px-4 py-3 text-sm text-ink">
                        Anda sudah punya kunjungan {openVisit.purpose === 'MCU' ? 'Medical Check Up' : 'Pelayanan Umum'} hari ini. Pilih tujuan lain untuk membuat
                        kunjungan kedua, atau{' '}
                        <Link href={`/antrian?visitId=${openVisit.id}`} className="font-semibold text-royal underline">
                            kembali ke kunjungan tersebut
                        </Link>
                        .
                    </p>
                )}

                <section className="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <StepTitle number={1} title="Foto wajah" done={photoTakenToday} />
                    <p className="mt-1 mb-4 text-sm leading-5 text-slate-500">
                        Ambil foto wajah langsung dari kamera. Foto membantu petugas mencocokkan identitas Anda saat datang ke klinik.
                    </p>
                    <CameraCapture photo={photoTakenToday ? photo : null} onSave={savePhoto} saving={isSavingPhoto} error={photoError} />

                    {!photoTakenToday && (
                        <label className="mt-4 flex cursor-pointer items-start gap-2 text-xs leading-5 text-slate-500">
                            <input type="checkbox" checked={skipPhoto} onChange={(event) => setSkipPhoto(event.target.checked)} className="mt-0.5 accent-royal" />
                            Perangkat saya tidak memiliki kamera. Lanjut tanpa foto, dan foto akan diambil petugas Front Office.
                        </label>
                    )}
                </section>

                <StepTitle number={2} title="Pilih tujuan kunjungan" done={false} />
                {!canChoosePurpose && (
                    <p className="mt-1 flex items-center gap-1.5 text-xs text-slate-500">
                        <Camera size={14} />
                        Ambil foto wajah terlebih dahulu untuk memilih tujuan kunjungan.
                    </p>
                )}

                <div className="mt-3 space-y-3">
                    {purposeOptions.map((option) => (
                        <PurposeCard
                            key={option.value}
                            option={option}
                            isProcessing={processingPurpose === option.value}
                            disabled={isProcessing || !option.isAvailable || !canChoosePurpose}
                            onSelect={() => startVisit(option.value)}
                        />
                    ))}
                </div>

                {errorMessage && (
                    <div role="alert" className="mt-4 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                        <AlertCircle size={20} className="mt-0.5 shrink-0" />
                        <p>{errorMessage}</p>
                    </div>
                )}

                <div className="mt-4 flex items-start gap-3 rounded-xl bg-blue-50/80 p-3">
                    <Info size={20} strokeWidth={1.7} className="mt-0.5 shrink-0 text-sky" />
                    <p className="text-xs leading-5 text-slate-600">
                        Pastikan Anda memilih layanan yang sesuai dengan kebutuhan kunjungan. Setelah memilih, Anda akan diarahkan untuk mengisi
                        persetujuan pemeriksaan. Hasil antropometri dari Front Office dapat Anda lihat langsung di halaman antrean.
                    </p>
                </div>
            </div>
        </PatientLayout>
    );
}

/** Judul langkah bernomor; centang hijau bila langkah sudah selesai. */
function StepTitle({ number, title, done }: { number: number; title: string; done: boolean }) {
    return (
        <h2 className="flex items-center gap-2 text-base font-bold text-ink">
            {done ? (
                <CheckCircle2 size={22} className="text-emerald-600" />
            ) : (
                <span className="flex h-6 w-6 items-center justify-center rounded-full bg-blue-50 text-xs font-bold text-royal">{number}</span>
            )}
            {title}
        </h2>
    );
}

type PurposeCardProps = {
    option: PurposeOption;
    isProcessing: boolean;
    disabled: boolean;
    onSelect: () => void;
};

/** Tombol kartu untuk memilih satu tujuan kunjungan. */
function PurposeCard({ option, isProcessing, disabled, onSelect }: PurposeCardProps) {
    const Icon = option.icon;

    return (
        <button
            type="button"
            disabled={disabled}
            onClick={onSelect}
            aria-describedby={option.isAvailable ? undefined : `${option.value}-unavailable`}
            className={cn(
                'group w-full rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-sm transition duration-200 sm:p-5',
                option.isAvailable ? 'enabled:hover:border-blue-300 enabled:hover:shadow-md disabled:cursor-not-allowed disabled:opacity-60' : 'cursor-not-allowed opacity-60',
            )}
        >
            <div className="flex items-center gap-4">
                <div
                    className={cn(
                        'flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-royal transition',
                        option.isAvailable && !disabled && 'group-hover:bg-ink group-hover:text-white',
                    )}
                >
                    {isProcessing ? (
                        <span className="h-5 w-5 animate-spin rounded-full border-2 border-current border-t-transparent" />
                    ) : (
                        <Icon size={24} strokeWidth={1.7} />
                    )}
                </div>

                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="text-base font-bold text-ink sm:text-lg">{option.title}</h2>
                        {!option.isAvailable && (
                            <span id={`${option.value}-unavailable`} className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-500">
                                Segera hadir
                            </span>
                        )}
                    </div>
                    <p className="mt-1 text-sm leading-5 text-slate-500">{option.description}</p>
                </div>

                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-50 text-slate-400 transition group-hover:bg-blue-50 group-hover:text-royal">
                    <ChevronRight size={20} strokeWidth={1.8} />
                </div>
            </div>

            <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-3">
                <span className={cn('text-xs font-semibold', option.isAvailable ? 'text-sky' : 'text-slate-400')}>
                    {isProcessing ? 'Memproses kunjungan...' : option.actionLabel}
                </span>
                <span className="text-xs text-slate-400">{option.hint}</span>
            </div>
        </button>
    );
}
