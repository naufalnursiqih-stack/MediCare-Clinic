import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import { inputClass } from '@/components/form/input-styles';
import { buttonClass } from '@/lib/cms';

type SelectFilter = {
    name: string;
    label: string;
    options: { value: string; label: string }[];
};

type FilterBarProps = {
    filters: Record<string, string>;
    searchPlaceholder: string;
    selects?: SelectFilter[];
};

/** Kolom pencarian + filter dropdown. Hasilnya dikirim sebagai query string (?search=...&status=...). */
export default function FilterBar({ filters, searchPlaceholder, selects = [] }: FilterBarProps) {
    const [values, setValues] = useState<Record<string, string>>(filters);

    function apply(next: Record<string, string>) {
        const query = Object.fromEntries(Object.entries(next).filter(([key, value]) => value && key !== 'page'));
        router.get(window.location.pathname, query, { preserveState: true });
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        apply(values);
    }

    function handleSelect(name: string, value: string) {
        const next = { ...values, [name]: value };
        setValues(next);
        apply(next);
    }

    return (
        <form onSubmit={handleSubmit} className="mb-5 flex flex-col gap-3 lg:flex-row">
            <div className="relative flex-1">
                <Search size={17} className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-muted-icon" />
                <input
                    type="search"
                    value={values.search ?? ''}
                    onChange={(event) => setValues({ ...values, search: event.target.value })}
                    placeholder={searchPlaceholder}
                    className={inputClass(undefined, 'pl-11')}
                />
            </div>

            {selects.map((select) => (
                <select
                    key={select.name}
                    aria-label={select.label}
                    value={values[select.name] ?? ''}
                    onChange={(event) => handleSelect(select.name, event.target.value)}
                    className={inputClass(undefined, 'lg:w-52')}
                >
                    <option value="">{select.label}</option>
                    {select.options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
            ))}

            <button type="submit" className={buttonClass.primary}>
                Cari
            </button>
        </form>
    );
}
