
"use client";

import {
  useRef,
  useState,
  type PointerEvent,
} from "react";

interface ConsentSignatureProps {
  onPreview: (signature: string) => void;
}

export default function ConsentSignature({
  onPreview,
}: ConsentSignatureProps) {
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const [hasSignature, setHasSignature] = useState(false);
  const [isDrawing, setIsDrawing] = useState(false);

  function getCanvasCoordinates(
    event: PointerEvent<HTMLCanvasElement>
  ) {
    const canvas = canvasRef.current;

    if (!canvas) return null;

    const rect = canvas.getBoundingClientRect();

    return {
      x: (event.clientX - rect.left) * (canvas.width / rect.width),
      y: (event.clientY - rect.top) * (canvas.height / rect.height),
    };
  }

  function handlePointerDown(
    event: PointerEvent<HTMLCanvasElement>
  ) {
    const canvas = canvasRef.current;
    const context = canvas?.getContext("2d");
    const point = getCanvasCoordinates(event);

    if (!context || !point) return;

    event.currentTarget.setPointerCapture(event.pointerId);

    context.beginPath();
    context.moveTo(point.x, point.y);

    setIsDrawing(true);
  }

  function handlePointerMove(
    event: PointerEvent<HTMLCanvasElement>
  ) {
    if (!isDrawing) return;

    const canvas = canvasRef.current;
    const context = canvas?.getContext("2d");
    const point = getCanvasCoordinates(event);

    if (!context || !point) return;

    context.lineWidth = 2.5;
    context.lineCap = "round";
    context.lineJoin = "round";
    context.strokeStyle = "#163B68";

    context.lineTo(point.x, point.y);
    context.stroke();

    setHasSignature(true);
  }

  function handlePointerUp() {
    setIsDrawing(false);
  }

  function handleReset() {
    const canvas = canvasRef.current;
    const context = canvas?.getContext("2d");

    if (!canvas || !context) return;

    context.clearRect(0, 0, canvas.width, canvas.height);

    setHasSignature(false);
    setIsDrawing(false);
  }

  function handlePreview() {
    const canvas = canvasRef.current;

    if (!canvas || !hasSignature) return;

    onPreview(canvas.toDataURL("image/png"));
  }

  return (
    <section className="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
      <div>
        <h2 className="text-base font-bold text-[#163B68]">
          Tanda Tangan Digital
        </h2>

        <p className="mt-2 text-sm leading-6 text-slate-500">
          Bubuhkan tanda tangan Anda pada area di bawah ini
          menggunakan jari, stylus, atau mouse.
        </p>
      </div>

      <div className="mt-4 overflow-hidden rounded-xl border border-slate-300 bg-white">
        <canvas
          ref={canvasRef}
          width={900}
          height={300}
          onPointerDown={handlePointerDown}
          onPointerMove={handlePointerMove}
          onPointerUp={handlePointerUp}
          onPointerCancel={handlePointerUp}
          onLostPointerCapture={handlePointerUp}
          className="block h-40 w-full touch-none cursor-crosshair"
          aria-label="Area tanda tangan digital"
        />
      </div>

      <p className="mt-2 text-xs text-slate-400">
        Pastikan tanda tangan terlihat jelas sebelum melanjutkan.
      </p>

      <div className="mt-4 flex flex-col gap-3 sm:flex-row sm:justify-between">
        <button
          type="button"
          onClick={handleReset}
          disabled={!hasSignature}
          className="rounded-lg border border-slate-300 px-4 py-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
        >
          Hapus Tanda Tangan
        </button>

        <button
          type="button"
          onClick={handlePreview}
          disabled={!hasSignature}
          className="rounded-lg bg-[#163B68] px-5 py-3 text-sm font-semibold text-white transition hover:bg-[#102D50] disabled:cursor-not-allowed disabled:opacity-40"
        >
          Lihat Preview
        </button>
      </div>
    </section>
  );
}
