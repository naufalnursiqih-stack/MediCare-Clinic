import { Camera, LoaderCircle, RefreshCw, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

import { cn } from '@/lib/utils';

type CameraCaptureProps = {
    /** Foto tersimpan (data URL), ditampilkan sebelum kamera dibuka. */
    photo: string | null;
    /** Dipanggil dengan data URL JPEG setelah petugas/pasien menekan "Gunakan foto". */
    onSave: (photo: string) => void;
    saving?: boolean;
    error?: string;
    className?: string;
};

/** Lebar foto yang disimpan (px). Cukup untuk identitas, tetap kecil untuk database. */
const PHOTO_WIDTH = 480;

/**
 * Ambil foto wajah langsung dari kamera perangkat (HP / laptop) lewat browser.
 * Alur: Buka kamera → Ambil foto → pratinjau → Ulangi / Gunakan foto.
 */
export default function CameraCapture({ photo, onSave, saving = false, error, className }: CameraCaptureProps) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const [isOpen, setIsOpen] = useState(false);
    const [preview, setPreview] = useState<string | null>(null);
    const [cameraError, setCameraError] = useState('');

    const stopCamera = useCallback(() => {
        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
    }, []);

    useEffect(() => stopCamera, [stopCamera]);

    async function openCamera() {
        setCameraError('');
        setPreview(null);

        if (!navigator.mediaDevices?.getUserMedia) {
            setCameraError('Browser ini tidak mendukung kamera. Gunakan Chrome / Safari terbaru dengan alamat https.');
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 960 } }, audio: false });
            streamRef.current = stream;
            setIsOpen(true);
            requestAnimationFrame(() => {
                if (videoRef.current) {
                    videoRef.current.srcObject = stream;
                    void videoRef.current.play();
                }
            });
        } catch {
            setCameraError('Kamera tidak bisa dibuka. Izinkan akses kamera di browser, lalu coba lagi.');
        }
    }

    function closeCamera() {
        stopCamera();
        setIsOpen(false);
        setPreview(null);
    }

    function takePhoto() {
        const video = videoRef.current;
        if (!video || !video.videoWidth) return;

        const canvas = document.createElement('canvas');
        canvas.width = PHOTO_WIDTH;
        canvas.height = Math.round((video.videoHeight / video.videoWidth) * PHOTO_WIDTH);
        canvas.getContext('2d')?.drawImage(video, 0, 0, canvas.width, canvas.height);
        setPreview(canvas.toDataURL('image/jpeg', 0.82));
    }

    function confirmPhoto() {
        if (!preview) return;
        onSave(preview);
        closeCamera();
    }

    return (
        <div className={cn('space-y-3', className)}>
            {isOpen ? (
                <div className="overflow-hidden rounded-xl border border-line bg-slate-900">
                    {preview ? (
                        <img src={preview} alt="Pratinjau foto" className="aspect-[4/3] w-full object-cover" />
                    ) : (
                        <video ref={videoRef} playsInline muted className="aspect-[4/3] w-full -scale-x-100 object-cover" />
                    )}

                    <div className="flex flex-wrap items-center justify-center gap-2 bg-white p-3">
                        {preview ? (
                            <>
                                <button type="button" onClick={() => setPreview(null)} className="inline-flex items-center gap-1.5 rounded-lg border border-line px-3 py-2 text-sm font-semibold text-slate-600 hover:border-primary">
                                    <RefreshCw size={15} />
                                    Ulangi
                                </button>
                                <button type="button" onClick={confirmPhoto} className="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-white hover:bg-navy">
                                    <Camera size={15} />
                                    Gunakan foto
                                </button>
                            </>
                        ) : (
                            <button type="button" onClick={takePhoto} className="inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-navy">
                                <Camera size={15} />
                                Ambil foto
                            </button>
                        )}
                        <button type="button" onClick={closeCamera} className="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold text-slate-500 hover:text-navy">
                            <X size={15} />
                            Batal
                        </button>
                    </div>
                </div>
            ) : (
                <div className="flex items-center gap-4">
                    <div className="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-line bg-surface">
                        {photo ? <img src={photo} alt="Foto pasien" className="h-full w-full object-cover" /> : <Camera size={28} className="text-slate-300" />}
                    </div>
                    <button
                        type="button"
                        onClick={openCamera}
                        disabled={saving}
                        className="inline-flex items-center gap-2 rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold text-navy transition hover:border-primary disabled:opacity-60"
                    >
                        {saving ? <LoaderCircle size={16} className="animate-spin" /> : <Camera size={16} />}
                        {photo ? 'Ganti foto' : 'Buka kamera'}
                    </button>
                </div>
            )}

            {(cameraError || error) && (
                <p role="alert" className="text-xs text-red-600">
                    {cameraError || error}
                </p>
            )}
        </div>
    );
}
