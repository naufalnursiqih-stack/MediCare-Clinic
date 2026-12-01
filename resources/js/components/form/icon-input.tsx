import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

type IconInputProps = {
    icon: LucideIcon;
    /** Input atau select; beri class `pl-11` agar teks tidak tertimpa ikon. */
    children: ReactNode;
};

/** Membungkus input dengan ikon di sisi kiri. */
export default function IconInput({ icon: Icon, children }: IconInputProps) {
    return (
        <div className="relative">
            <Icon size={18} className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-muted-icon" />
            {children}
        </div>
    );
}
