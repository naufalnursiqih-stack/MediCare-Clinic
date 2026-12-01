import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';

import { cn } from '@/lib/utils';

type BackLinkProps = {
    href: string;
    children: ReactNode;
    className?: string;
};

/** Link "Kembali ..." dengan ikon panah kiri. */
export default function BackLink({ href, children, className }: BackLinkProps) {
    return (
        <Link
            href={href}
            className={cn(
                'inline-flex items-center gap-2 text-sm font-medium text-primary transition hover:text-navy',
                className,
            )}
        >
            <ArrowLeft size={17} />
            {children}
        </Link>
    );
}
