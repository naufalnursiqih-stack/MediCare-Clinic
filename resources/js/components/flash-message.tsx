import { usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, X } from 'lucide-react';
import { useEffect, useState } from 'react';

import { cn } from '@/lib/utils';

/**
 * Notifikasi singkat dari `Inertia::flash('success' | 'error', ...)` di controller.
 * Hilang otomatis setelah beberapa detik atau saat ditutup.
 */
export default function FlashMessage() {
    const { flash, props } = usePage();
    // Penolakan aksi antrean (mis. pasien sedang di unit lain) dikirim sebagai error validasi "station".
    const stationError = (props.errors as Record<string, string | undefined> | undefined)?.station;
    const [message, setMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

    useEffect(() => {
        if (stationError) {
            setMessage({ type: 'error', text: stationError });
        } else if (flash.error) {
            setMessage({ type: 'error', text: flash.error });
        } else if (flash.success) {
            setMessage({ type: 'success', text: flash.success });
        }
    }, [flash, stationError]);

    useEffect(() => {
        if (!message) return;

        const timer = setTimeout(() => setMessage(null), message.type === 'error' ? 8000 : 5000);

        return () => clearTimeout(timer);
    }, [message]);

    if (!message) {
        return null;
    }

    const isError = message.type === 'error';
    const Icon = isError ? AlertCircle : CheckCircle2;

    return (
        <div className="pointer-events-none fixed inset-x-0 top-24 z-[60] flex justify-center px-4">
            <div
                role={isError ? 'alert' : 'status'}
                className={cn(
                    'pointer-events-auto flex w-full max-w-lg items-start gap-3 rounded-xl border p-4 text-sm shadow-lg',
                    isError ? 'border-red-200 bg-red-50 text-red-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800',
                )}
            >
                <Icon size={19} className="mt-0.5 shrink-0" />
                <p className="flex-1 leading-5">{message.text}</p>
                <button type="button" onClick={() => setMessage(null)} aria-label="Tutup notifikasi">
                    <X size={17} />
                </button>
            </div>
        </div>
    );
}
