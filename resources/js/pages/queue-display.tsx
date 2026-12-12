import { Head, usePoll } from '@inertiajs/react';
import { BellRing, Volume2, VolumeX } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { cn } from '@/lib/utils';

/** Layar TV diperbarui setiap 5 detik. */
const REFRESH_INTERVAL_MS = 5000;

type Call = { id: number | string; queueNumber: string | null; unit: string; calledAt: string | null };
type UnitBoard = { code: string; unit: string; serving: (string | null)[]; next: (string | null)[]; waiting: number; estimatedMinutes: number };

type QueueDisplayProps = {
    calls: Call[];
    units: UnitBoard[];
    doctor: { serving: (string | null)[]; next: (string | null)[] };
    clinicName: string;
};

/**
 * Layar TV antrean ruang tunggu, gaya papan bandara: panggilan terbaru besar di atas,
 * lalu daftar unit dengan nomor yang sedang diperiksa dan nomor berikutnya. Hanya nomor, tanpa nama.
 */
export default function QueueDisplay({ calls, units, doctor, clinicName }: QueueDisplayProps) {
    usePoll(REFRESH_INTERVAL_MS);
    const [soundOn, setSoundOn] = useState(false);
    const [now, setNow] = useState(() => new Date());
    const announced = useRef<Set<string>>(new Set());
    const firstLoad = useRef(true);

    useEffect(() => {
        const timer = setInterval(() => setNow(new Date()), 1000);

        return () => clearInterval(timer);
    }, []);

    // Umumkan panggilan baru dengan suara (setelah petugas menekan "Aktifkan suara").
    useEffect(() => {
        const fresh = calls.filter((call) => !announced.current.has(`${call.id}-${call.calledAt}`));
        fresh.forEach((call) => announced.current.add(`${call.id}-${call.calledAt}`));

        if (firstLoad.current) {
            firstLoad.current = false;

            return;
        }

        if (!soundOn || !('speechSynthesis' in window)) return;

        [...fresh].reverse().forEach((call) => {
            const number = (call.queueNumber ?? '').replace('-', ' ').split('').join(' ');
            const utterance = new SpeechSynthesisUtterance(`Nomor antrean ${number}, silakan menuju ${call.unit}`);
            utterance.lang = 'id-ID';
            utterance.rate = 0.9;
            window.speechSynthesis.speak(utterance);
        });
    }, [calls, soundOn]);

    const [latest, ...previous] = calls;

    return (
        <div className="min-h-screen bg-slate-950 p-6 text-white lg:p-10">
            <Head title="Layar Antrean" />

            <header className="mb-6 flex items-center justify-between">
                <div>
                    <p className="text-sm tracking-[0.3em] text-sky-300 uppercase">Layar Antrean MCU</p>
                    <h1 className="text-3xl font-bold">{clinicName}</h1>
                </div>
                <div className="flex items-center gap-4">
                    <button
                        type="button"
                        onClick={() => setSoundOn((value) => !value)}
                        className="flex items-center gap-2 rounded-xl border border-white/20 px-4 py-2 text-sm"
                    >
                        {soundOn ? <Volume2 size={18} /> : <VolumeX size={18} />}
                        {soundOn ? 'Suara aktif' : 'Aktifkan suara'}
                    </button>
                    <p className="font-mono text-4xl tabular-nums">{now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}</p>
                </div>
            </header>

            <section className="mb-8 grid gap-4 lg:grid-cols-[2fr_1fr]">
                <div className={cn('flex min-h-48 items-center gap-6 rounded-3xl p-8', latest ? 'bg-violet-600' : 'bg-white/5')}>
                    {latest ? (
                        <>
                            <BellRing size={64} className="shrink-0 animate-bounce" />
                            <div>
                                <p className="text-xl text-violet-100">Dipanggil</p>
                                <p className="font-mono text-8xl font-bold tracking-wider">{latest.queueNumber}</p>
                                <p className="mt-2 text-3xl font-semibold">→ {latest.unit}</p>
                            </div>
                        </>
                    ) : (
                        <p className="text-2xl text-slate-400">Belum ada panggilan.</p>
                    )}
                </div>
                <div className="rounded-3xl bg-white/5 p-6">
                    <p className="mb-3 text-sm tracking-widest text-slate-400 uppercase">Panggilan sebelumnya</p>
                    <ul className="space-y-2">
                        {previous.slice(0, 5).map((call) => (
                            <li key={call.id} className="flex items-center justify-between text-2xl">
                                <span className="font-mono font-bold">{call.queueNumber}</span>
                                <span className="text-lg text-slate-300">{call.unit}</span>
                            </li>
                        ))}
                        {previous.length === 0 && <li className="text-slate-500">—</li>}
                    </ul>
                </div>
            </section>

            <section className="overflow-hidden rounded-3xl border border-white/10">
                <div className="grid grid-cols-[2fr_1.4fr_2fr_1fr] bg-white/10 px-6 py-3 text-sm tracking-widest text-slate-300 uppercase">
                    <span>Unit</span>
                    <span>Sedang diperiksa</span>
                    <span>Berikutnya</span>
                    <span className="text-right">Estimasi</span>
                </div>
                <BoardRow unit="Dokter Pemeriksa (Poli MCU)" serving={doctor.serving} next={doctor.next} />
                {units.map((unit) => (
                    <BoardRow key={unit.code} unit={unit.unit} serving={unit.serving} next={unit.next} estimate={`± ${unit.estimatedMinutes} mnt`} />
                ))}
            </section>
        </div>
    );
}

function BoardRow({ unit, serving, next, estimate }: { unit: string; serving: (string | null)[]; next: (string | null)[]; estimate?: string }) {
    return (
        <div className="grid grid-cols-[2fr_1.4fr_2fr_1fr] items-center border-t border-white/10 px-6 py-4 text-2xl">
            <span className="font-semibold">{unit}</span>
            <span className="font-mono text-amber-300">{serving.filter(Boolean).join(' · ') || '—'}</span>
            <span className="font-mono text-sky-300">{next.filter(Boolean).join(' · ') || '—'}</span>
            <span className="text-right text-lg text-slate-400">{estimate ?? ''}</span>
        </div>
    );
}
