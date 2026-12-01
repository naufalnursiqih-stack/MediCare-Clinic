import { router } from '@inertiajs/react';
import { useState } from 'react';

import { statusLabels } from '@/lib/cms';
import { cn } from '@/lib/utils';

type StatusSelectProps = {
    /** URL endpoint status di aplikasi ini, contoh: `/cms/companies/1/status`. */
    url: string;
    value: string;
    options: string[];
    disabled?: boolean;
};

/** Dropdown untuk mengubah status data (PATCH .../status) dengan konfirmasi. */
export default function StatusSelect({ url, value, options, disabled }: StatusSelectProps) {
    const [isSaving, setIsSaving] = useState(false);

    function handleChange(status: string) {
        if (!window.confirm(`Ubah status menjadi "${statusLabels[status] ?? status}"?`)) {
            return;
        }

        router.patch(url, { status }, {
            preserveScroll: true,
            onStart: () => setIsSaving(true),
            onFinish: () => setIsSaving(false),
        });
    }

    return (
        <select
            aria-label="Ubah status"
            value={value}
            disabled={disabled || isSaving}
            onChange={(event) => handleChange(event.target.value)}
            className={cn(
                'rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs font-semibold text-slate-700 outline-none focus:border-primary',
                (disabled || isSaving) && 'cursor-not-allowed opacity-60',
            )}
        >
            {options.map((option) => (
                <option key={option} value={option}>
                    {statusLabels[option] ?? option}
                </option>
            ))}
        </select>
    );
}
