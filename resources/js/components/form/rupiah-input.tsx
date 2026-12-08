import { inputClass } from '@/components/form/input-styles';

type RupiahInputProps = {
    id: string;
    /** Nilai angka tanpa pemisah, contoh "450000". */
    value: string;
    onChange: (value: string) => void;
    error?: string;
    placeholder?: string;
};

/** Tampilkan angka dengan pemisah ribuan gaya Indonesia, contoh 450000 → 450.000. */
function formatThousands(digits: string): string {
    return digits === '' ? '' : Number(digits).toLocaleString('id-ID', { maximumFractionDigits: 0 });
}

/**
 * Input harga dengan template Rupiah: awalan "Rp" dan titik pemisah ribuan saat diketik.
 * Nilai yang dikirim tetap angka polos agar validasi `numeric` di server berlaku.
 */
export default function RupiahInput({ id, value, onChange, error, placeholder = '0' }: RupiahInputProps) {
    const digits = String(value ?? '').replace(/\.\d+$/, '').replace(/\D/g, '');

    return (
        <div className="relative">
            <span className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-sm font-semibold text-slate-500">Rp</span>
            <input
                id={id}
                inputMode="numeric"
                autoComplete="off"
                value={formatThousands(digits)}
                placeholder={placeholder}
                onChange={(event) => onChange(event.target.value.replace(/\D/g, '').replace(/^0+(?=\d)/, ''))}
                className={inputClass(error, 'pl-11 text-right font-semibold tabular-nums')}
            />
        </div>
    );
}
