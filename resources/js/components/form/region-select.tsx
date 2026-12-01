import type { FocusEvent } from 'react';

import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import type { Region } from '@/types';

type RegionSelectProps = {
    name: string;
    label: string;
    /** Teks pilihan kosong, contoh: "Pilih provinsi". */
    placeholder: string;
    /** Teks saat data sedang dimuat, contoh: "Memuat provinsi...". */
    loadingText: string;
    options: Region[];
    value: string;
    isLoading: boolean;
    disabled: boolean;
    error?: string;
    onChange: (value: string) => void;
    onBlur: (event: FocusEvent<HTMLSelectElement>) => void;
};

/** Dropdown wilayah (provinsi, kab/kota, kecamatan, atau kelurahan/desa). */
export default function RegionSelect({
    name,
    label,
    placeholder,
    loadingText,
    options,
    value,
    isLoading,
    disabled,
    error,
    onChange,
    onBlur,
}: RegionSelectProps) {
    return (
        <FormField id={name} label={label} error={error}>
            <select
                id={name}
                name={name}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                onBlur={onBlur}
                required
                disabled={disabled || isLoading}
                aria-invalid={!!error}
                className={inputClass(error)}
            >
                <option value="">{isLoading ? loadingText : placeholder}</option>

                {options.map((region) => (
                    <option key={region.id} value={region.id}>
                        {region.name}
                    </option>
                ))}
            </select>
        </FormField>
    );
}
