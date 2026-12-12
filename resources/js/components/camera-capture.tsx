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

/** Kamera pilihan terakhir disimpan di browser, supaya tidak perlu memilih ulang. */
const CAMERA_STORAGE_KEY = 'meidac.camera-device';

/** Kamera virtual (aplikasi meeting/screen share) dan kamera inframerah tidak menghasilkan foto wajah biasa. */
const UNSUITABLE_CAMERA = /virtual|\bir\b|infrared|obs|eshare|snap camera|manycam/i;

/** Pesan yang mudah dipahami untuk tiap jenis kegagalan kamera dari browser. */
function cameraErrorMessage(error: unknown): string {
    const name = error instanceof DOMException ? error.name : '';

    switch (name) {
        case 'NotAllowedError':
        case 'SecurityError':
            return 'Akses kamera ditolak. Klik ikon gembok/kamera di address bar, pilih Izinkan (Allow), lalu coba lagi.';
        case 'NotFoundError':
        case 'OverconstrainedError':
            return 'Kamera tidak ditemukan. Pastikan kamera terpasang, lalu coba lagi.';
        case 'NotReadableError':
        case 'AbortError':
            return 'Kamera sedang dipakai aplikasi lain (mis. Zoom/Meet/Teams). Tutup aplikasi tersebut, lalu coba lagi.';
        default:
            return 'Kamera tidak bisa dibuka. Coba pilih kamera lain atau muat ulang halaman.';
    }
}

/**
 * Ambil foto wajah langsung dari kamera perangkat (HP / laptop) lewat browser.
 * Alur: Buka kamera → Ambil foto → pratinjau → Ulangi / Gunakan foto.
 * Bila perangkat punya beberapa kamera, pengguna bisa memilih kamera yang dipakai.
 * Kamera depan dipakai; layar dan foto yang tersimpan sama-sama tampil seperti cermin.
 */
export default function CameraCapture({ photo, onSave, saving = false, error, className }: CameraCaptureProps) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const [stream, setStream] = useState<MediaStream | null>(null);
    const [isStarting, setIsStarting] = useState(false);
    const [isVideoReady, setIsVideoReady] = useState(false);
    const [preview, setPreview] = useState<string | null>(null);
    const [cameraError, setCameraError] = useState('');
    const [devices, setDevices] = useState<MediaDeviceInfo[]>([]);
    const [deviceId, setDeviceId] = useState<string>(() => (typeof window === 'undefined' ? '' : (window.localStorage.getItem(CAMERA_STORAGE_KEY) ?? '')));

    const stopStream = useCallback((current: MediaStream | null) => {
        current?.getTracks().forEach((track) => track.stop());
    }, []);

    // Kamera dimatikan saat komponen ditutup / halaman berpindah.
    useEffect(() => () => stopStream(stream), [stream, stopStream]);

    // Video baru ada di DOM setelah render, jadi stream dipasang di sini (bukan langsung setelah getUserMedia).
    useEffect(() => {
        const video = videoRef.current;

        if (!video || !stream || preview) {
            return;
        }

        video.srcObject = stream;
        void video.play().catch(() => undefined);
    }, [stream, preview]);

    async function startCamera(requestedDeviceId: string) {
        setCameraError('');
        setPreview(null);
        setIsVideoReady(false);

        if (!window.isSecureContext) {
            setCameraError(`Kamera hanya bisa dipakai lewat https atau localhost. Buka aplikasi lewat http://localhost${window.location.port ? `:${window.location.port}` : ''} untuk uji di komputer ini.`);
            return;
        }

        if (!navigator.mediaDevices?.getUserMedia) {
            setCameraError('Browser ini tidak mendukung kamera. Gunakan Chrome, Edge, atau Safari versi terbaru.');
            return;
        }

        setIsStarting(true);
        stopStream(stream);

        try {
            const video: MediaTrackConstraints = requestedDeviceId
                ? { deviceId: { exact: requestedDeviceId }, width: { ideal: 960 } }
                : { facingMode: 'user', width: { ideal: 960 } };
            let nextStream = await navigator.mediaDevices.getUserMedia({ video, audio: false });

            // Daftar kamera (beserta namanya) baru tersedia setelah izin kamera diberikan.
            const cameras = (await navigator.mediaDevices.enumerateDevices()).filter((device) => device.kind === 'videoinput');
            const activeId = nextStream.getVideoTracks()[0]?.getSettings().deviceId ?? '';
            const activeCamera = cameras.find((camera) => camera.deviceId === activeId);
            const betterCamera = cameras.find((camera) => !UNSUITABLE_CAMERA.test(camera.label));

            // Tanpa pilihan tersimpan, browser kadang membuka kamera virtual/IR: pindah ke kamera biasa.
            if (!requestedDeviceId && activeCamera && UNSUITABLE_CAMERA.test(activeCamera.label) && betterCamera) {
                stopStream(nextStream);
                nextStream = await navigator.mediaDevices.getUserMedia({ video: { deviceId: { exact: betterCamera.deviceId }, width: { ideal: 960 } }, audio: false });
            }

            const usedId = nextStream.getVideoTracks()[0]?.getSettings().deviceId ?? '';
            setDevices(cameras);
            setDeviceId(usedId);
            window.localStorage.setItem(CAMERA_STORAGE_KEY, usedId);
            setStream(nextStream);
        } catch (exception) {
            // Kamera tersimpan sudah tidak ada (mis. webcam USB dicabut): coba lagi dengan kamera bawaan.
            if (requestedDeviceId && exception instanceof DOMException && ['NotFoundError', 'OverconstrainedError'].includes(exception.name)) {
                window.localStorage.removeItem(CAMERA_STORAGE_KEY);
                setIsStarting(false);
                await startCamera('');
                return;
            }

            setCameraError(cameraErrorMessage(exception));
        } finally {
            setIsStarting(false);
        }
    }

    function closeCamera() {
        stopStream(stream);
        setStream(null);
        setPreview(null);
        setIsVideoReady(false);
    }

    function takePhoto() {
        const video = videoRef.current;

        if (!video || !video.videoWidth) {
            setCameraError('Gambar kamera belum muncul. Tunggu sebentar atau pilih kamera lain.');
            return;
        }

        const canvas = document.createElement('canvas');
        canvas.width = PHOTO_WIDTH;
        canvas.height = Math.round((video.videoHeight / video.videoWidth) * PHOTO_WIDTH);
        const context = canvas.getContext('2d');

        // Foto disimpan seperti tampilan cermin di layar (kamera depan), bukan terbalik.
        context?.translate(canvas.width, 0);
        context?.scale(-1, 1);
        context?.drawImage(video, 0, 0, canvas.width, canvas.height);
        setPreview(canvas.toDataURL('image/jpeg', 0.82));
    }

    function confirmPhoto() {
        if (!preview) {
            return;
        }

        onSave(preview);
        closeCamera();
    }

    const isOpen = stream !== null;

    return (
        <div className={cn('space-y-3', className)}>
            {isOpen ? (
                <div className="overflow-hidden rounded-xl border border-line bg-slate-900">
                    {preview ? (
                        <img src={preview} alt="Pratinjau foto" className="aspect-[4/3] w-full object-cover" />
                    ) : (
                        <div className="relative">
                            <video
                                ref={videoRef}
                                autoPlay
                                playsInline
                                muted
                                onLoadedData={() => setIsVideoReady(true)}
                                className="aspect-[4/3] w-full -scale-x-100 object-cover"
                            />
                            {!isVideoReady && (
                                <div className="absolute inset-0 flex items-center justify-center gap-2 text-sm text-slate-300">
                                    <LoaderCircle size={18} className="animate-spin" />
                                    Menyalakan kamera...
                                </div>
                            )}
                        </div>
                    )}

                    <div className="space-y-3 bg-white p-3">
                        {devices.length > 1 && !preview && (
                            <label className="flex items-center gap-2 text-xs text-slate-500">
                                Kamera
                                <select
                                    value={deviceId}
                                    onChange={(event) => void startCamera(event.target.value)}
                                    className="min-w-0 flex-1 rounded-lg border border-line bg-white px-2 py-1.5 text-sm text-navy"
                                >
                                    {devices.map((device, index) => (
                                        <option key={device.deviceId} value={device.deviceId}>
                                            {device.label || `Kamera ${index + 1}`}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}

                        <div className="flex flex-wrap items-center justify-center gap-2">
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
                                <button
                                    type="button"
                                    onClick={takePhoto}
                                    disabled={!isVideoReady}
                                    className="inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-navy disabled:opacity-50"
                                >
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
                </div>
            ) : (
                <div className="flex items-center gap-4">
                    <div className="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-line bg-surface">
                        {photo ? <img src={photo} alt="Foto pasien" className="h-full w-full object-cover" /> : <Camera size={28} className="text-slate-300" />}
                    </div>
                    <button
                        type="button"
                        onClick={() => void startCamera(deviceId)}
                        disabled={saving || isStarting}
                        className="inline-flex items-center gap-2 rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold text-navy transition hover:border-primary disabled:opacity-60"
                    >
                        {saving || isStarting ? <LoaderCircle size={16} className="animate-spin" /> : <Camera size={16} />}
                        {isStarting ? 'Membuka kamera...' : photo ? 'Ganti foto' : 'Buka kamera'}
                    </button>
                </div>
            )}

            {(cameraError || error) && (
                <p role="alert" className="text-xs leading-5 text-red-600">
                    {cameraError || error}
                </p>
            )}
        </div>
    );
}
