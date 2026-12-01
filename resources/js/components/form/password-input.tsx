import { Eye, EyeOff } from 'lucide-react';
import { useState, type InputHTMLAttributes } from 'react';

import { inputClass } from '@/components/form/input-styles';

type PasswordInputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'type' | 'className'> & {
    error?: string;
};

/** Input password dengan tombol tampil/sembunyikan. */
export default function PasswordInput({ error, ...props }: PasswordInputProps) {
    const [isVisible, setIsVisible] = useState(false);
    const Icon = isVisible ? EyeOff : Eye;

    return (
        <div className="relative">
            <input
                {...props}
                type={isVisible ? 'text' : 'password'}
                aria-invalid={!!error}
                className={inputClass(error, 'pr-12')}
            />

            <button
                type="button"
                onClick={() => setIsVisible((visible) => !visible)}
                aria-label={isVisible ? 'Sembunyikan password' : 'Tampilkan password'}
                className="absolute top-1/2 right-4 -translate-y-1/2 text-muted-icon hover:text-primary"
            >
                <Icon size={19} />
            </button>
        </div>
    );
}
