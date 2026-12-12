import { useRef, useState, type PointerEvent } from 'react';

const STROKE_COLOR = '#163B68';
const STROKE_WIDTH = 2.5;

type ConsentSignatureProps = {
    /** Dipanggil dengan gambar tanda tangan (data URL PNG). */
    onPreview: (signature: string) => void;
    /** Label tombol lanjut (bawaan: "Lihat Preview"). */
    submitLabel?: string;
    disabled?: boolean;
};

/** Area tanda tangan digital berbasis canvas (jari, stylus, atau mouse). */
export default function ConsentSignature({ onPreview, submitLabel = 'Lihat Preview', disabled = false }: ConsentSignatureProps) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const [isDrawing, setIsDrawing] = useState(false);
    const [hasSignature, setHasSignature] = useState(false);

    function getContext() {
        return canvasRef.current?.getContext('2d') ?? null;
    }

    /** Mengubah posisi pointer di layar menjadi koordinat di dalam canvas. */
    function getPoint(event: PointerEvent<HTMLCanvasElement>) {
        const canvas = event.currentTarget;
        const rect = canvas.getBoundingClientRect();

        return {
            x: (event.clientX - rect.left) * (canvas.width / rect.width),
            y: (event.clientY - rect.top) * (canvas.height / rect.height),
        };
    }

    function startDrawing(event: PointerEvent<HTMLCanvasElement>) {
        const context = getContext();
        if (!context) return;

        const { x, y } = getPoint(event);
        event.currentTarget.setPointerCapture(event.pointerId);

        context.beginPath();
        context.moveTo(x, y);
        setIsDrawing(true);
    }

    function draw(event: PointerEvent<HTMLCanvasElement>) {
        const context = getContext();
        if (!isDrawing || !context) return;

        const { x, y } = getPoint(event);

        context.lineWidth = STROKE_WIDTH;
        context.lineCap = 'round';
        context.lineJoin = 'round';
        context.strokeStyle = STROKE_COLOR;
        context.lineTo(x, y);
        context.stroke();

        setHasSignature(true);
    }

    function stopDrawing() {
        setIsDrawing(false);
    }

    function clearSignature() {
        const canvas = canvasRef.current;
        getContext()?.clearRect(0, 0, canvas?.width ?? 0, canvas?.height ?? 0);

        setHasSignature(false);
        setIsDrawing(false);
    }

    function showPreview() {
        if (canvasRef.current && hasSignature) {
            onPreview(canvasRef.current.toDataURL('image/png'));
        }
    }

    return (
        <section className="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <h2 className="text-base font-bold text-ink">Tanda Tangan Digital</h2>
            <p className="mt-2 text-sm leading-6 text-slate-500">
                Bubuhkan tanda tangan Anda pada area di bawah ini menggunakan jari, stylus, atau mouse.
            </p>

            <div className="mt-4 overflow-hidden rounded-xl border border-slate-300 bg-white">
                <canvas
                    ref={canvasRef}
                    width={900}
                    height={300}
                    onPointerDown={startDrawing}
                    onPointerMove={draw}
                    onPointerUp={stopDrawing}
                    onPointerCancel={stopDrawing}
                    onLostPointerCapture={stopDrawing}
                    className="block h-40 w-full cursor-crosshair touch-none"
                    aria-label="Area tanda tangan digital"
                />
            </div>

            <p className="mt-2 text-xs text-slate-400">Pastikan tanda tangan terlihat jelas sebelum melanjutkan.</p>

            <div className="mt-4 flex flex-col gap-3 sm:flex-row sm:justify-between">
                <button
                    type="button"
                    onClick={clearSignature}
                    disabled={!hasSignature}
                    className="rounded-lg border border-slate-300 px-4 py-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                >
                    Hapus Tanda Tangan
                </button>

                <button
                    type="button"
                    onClick={showPreview}
                    disabled={!hasSignature || disabled}
                    className="rounded-lg bg-ink px-5 py-3 text-sm font-semibold text-white transition hover:bg-ink-dark disabled:cursor-not-allowed disabled:opacity-40"
                >
                    {submitLabel}
                </button>
            </div>
        </section>
    );
}
