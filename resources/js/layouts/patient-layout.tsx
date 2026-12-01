import type { ReactNode } from 'react';

import FlashMessage from '@/components/flash-message';
import PatientHeader from '@/components/patient-header';
import { cn } from '@/lib/utils';

type PatientLayoutProps = {
    children: ReactNode;
    /** Class tambahan untuk elemen `<main>`, misalnya warna latar dan padding. */
    className?: string;
};

/** Layout halaman Portal Pasien: header di atas, konten mengisi sisa layar. */
export default function PatientLayout({ children, className }: PatientLayoutProps) {
    return (
        <div className="flex min-h-screen flex-col">
            <PatientHeader />
            <FlashMessage />
            <main className={cn('flex-1', className)}>{children}</main>
        </div>
    );
}
