import type { ReactNode } from 'react';

import { ConsentProvider } from '@/components/consent/consent-context';

/**
 * Layout persisten untuk halaman `/consent/*`.
 *
 * Dipasang lewat `Page.layout`, sehingga Inertia tidak me-mount ulang
 * provider saat pasien berpindah halaman dan pilihan persetujuan tetap tersimpan.
 */
export default function ConsentLayout({ children }: { children: ReactNode }) {
    return <ConsentProvider>{children}</ConsentProvider>;
}
