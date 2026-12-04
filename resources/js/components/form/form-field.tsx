import type { ReactNode } from 'react';

type FormFieldProps = {
    id: string;
    label: ReactNode;
    error?: string;
    children: ReactNode;
};

/** Label + input + pesan error untuk satu field formulir. */
export default function FormField({ id, label, error, children }: FormFieldProps) {
    return (
        <div className="space-y-2">
            <label htmlFor={id} className="block text-sm font-semibold text-navy">
                {label}
            </label>

            {children}

            {error && (
                <p id={`${id}-error`} role="alert" className="text-xs leading-5 text-red-600">
                    {error}
                </p>
            )}
        </div>
    );
}
