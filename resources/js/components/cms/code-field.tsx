import { CheckCircle2, RefreshCw, XCircle } from 'lucide-react';

import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import { buttonClass } from '@/lib/cms';

type CodeFieldProps = {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    /** Kode otomatis untuk data baru (melanjutkan pola kode yang ada). */
    suggestedCode: string | null;
    /** Kode yang sudah dipakai data lain, untuk cek langsung saat mengetik. */
    usedCodes: string[];
};

/** Apakah kode sudah dipakai data lain (tidak membedakan huruf besar/kecil). */
export function isCodeUsed(code: string, usedCodes: string[]): boolean {
    const normalized = code.trim().toUpperCase();

    return normalized !== '' && usedCodes.includes(normalized);
}

/** Kolom kode master: terisi otomatis, bisa diubah, dan langsung dicek apakah sudah terpakai. */
export default function CodeField({ label, value, onChange, error, suggestedCode, usedCodes }: CodeFieldProps) {
    const isUsed = isCodeUsed(value, usedCodes);

    return (
        <FormField id="code" label={label} error={error}>
            <div className="flex gap-2">
                <input
                    id="code"
                    value={value}
                    onChange={(event) => onChange(event.target.value.toUpperCase())}
                    className={inputClass(error || (isUsed ? 'used' : undefined), 'font-mono')}
                />
                {suggestedCode && value !== suggestedCode && (
                    <button type="button" title="Pakai kode otomatis" onClick={() => onChange(suggestedCode)} className={buttonClass.secondary}>
                        <RefreshCw size={15} />
                    </button>
                )}
            </div>
            {value.trim() !== '' &&
                (isUsed ? (
                    <p className="flex items-center gap-1 text-xs font-semibold text-red-600">
                        <XCircle size={13} /> Kode sudah terpakai
                    </p>
                ) : (
                    <p className="flex items-center gap-1 text-xs text-emerald-700">
                        <CheckCircle2 size={13} /> Kode tersedia{suggestedCode === value && ' · dibuat otomatis'}
                    </p>
                ))}
        </FormField>
    );
}
