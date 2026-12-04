import { Head, router } from '@inertiajs/react';
import { AlertCircle, ChevronRight, ClipboardPlus, Clock, Info, UserRoundPlus, type LucideIcon } from 'lucide-react';
import { useState } from 'react';

import PatientLayout from '@/layouts/patient-layout';
import { cn } from '@/lib/utils';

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
        actionLabel: 'Segera hadir',
        hint: 'Konsultasi dokter',
        icon: UserRoundPlus,
        isAvailable: false,
    },
];

/**
 * Pilih tujuan kunjungan. Saat ini klinik baru melayani MCU lewat portal;
 * server membuat kunjungan MCU lalu mengarahkan ke halaman persetujuan.
 */
export default function VisitStartPage() {
    const [isProcessing, setIsProcessing] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');

    function startVisit() {
        router.post(
            '/tujuan',
            {},
            {
                onStart: () => {
                    setIsProcessing(true);
                    setErrorMessage('');
                },
                onError: () => setErrorMessage('Kunjungan gagal dibuat. Silakan coba kembali.'),
                onNetworkError: () => setErrorMessage('Tidak dapat menghubungi server. Silakan coba kembali.'),
                onFinish: () => setIsProcessing(false),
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
                    <p className="mt-2 text-sm text-slate-500">Silakan pilih layanan kesehatan yang ingin Anda gunakan.</p>
                </div>

                <div className="space-y-3">
                    {purposeOptions.map((option) => (
                        <PurposeCard
                            key={option.value}
                            option={option}
                            isProcessing={isProcessing && option.isAvailable}
                            disabled={isProcessing || !option.isAvailable}
                            onSelect={startVisit}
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
                option.isAvailable ? 'hover:border-blue-300 hover:shadow-md disabled:cursor-not-allowed disabled:opacity-60' : 'cursor-not-allowed opacity-60',
            )}
        >
            <div className="flex items-center gap-4">
                <div
                    className={cn(
                        'flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-royal transition',
                        option.isAvailable && 'group-hover:bg-ink group-hover:text-white',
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
