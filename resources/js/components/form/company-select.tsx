import { Building2 } from 'lucide-react';

import FormField from '@/components/form/form-field';
import IconInput from '@/components/form/icon-input';
import { inputClass } from '@/components/form/input-styles';

/** Nilai pilihan perusahaan non-MOU (nama perusahaan diketik manual). */
export const OTHER_COMPANY_OPTION = 'Lainnya';

type CompanySelectProps = {
    companies?: { id: number; name: string }[];
    value: string;
    otherName: string;
    onChange: (value: string) => void;
    onOtherNameChange: (value: string) => void;
    error?: string;
    otherError?: string;
    /** Tampilkan opsi "Tidak ada" (untuk form CMS yang perusahaannya opsional). */
    allowEmpty?: boolean;
};

/** Dropdown perusahaan + input nama perusahaan bila memilih "Lainnya (Non-MOU)". */
export default function CompanySelect({
    companies,
    value,
    otherName,
    onChange,
    onOtherNameChange,
    error,
    otherError,
    allowEmpty = false,
}: CompanySelectProps) {
    const placeholder = companies === undefined ? 'Memuat perusahaan...' : allowEmpty ? 'Tidak ada' : 'Pilih perusahaan';

    return (
        <FormField id="companySelection" label="Perusahaan" error={error || otherError}>
            <IconInput icon={Building2}>
                <select
                    id="companySelection"
                    name="companySelection"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    aria-invalid={!!error}
                    className={inputClass(error || otherError, 'pl-11')}
                >
                    <option value="">{placeholder}</option>
                    {companies?.map((company) => (
                        <option key={company.id} value={company.id}>
                            {company.name}
                        </option>
                    ))}
                    <option value={OTHER_COMPANY_OPTION}>Lainnya (Non-MOU)</option>
                </select>
            </IconInput>

            {value === OTHER_COMPANY_OPTION && (
                <div className="mt-3 space-y-2">
                    <input
                        id="companyNameOther"
                        name="companyNameOther"
                        value={otherName}
                        onChange={(event) => onOtherNameChange(event.target.value)}
                        placeholder="Tuliskan nama perusahaan"
                        aria-invalid={!!otherError}
                        className={inputClass(otherError)}
                    />
                    <p className="text-xs leading-5 text-slate-500">
                        Pilih ini jika perusahaan belum memiliki kerja sama (MOU) dengan Klinik Klinika Medika Utama.
                    </p>
                </div>
            )}
        </FormField>
    );
}
