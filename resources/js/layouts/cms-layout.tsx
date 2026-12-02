import { Head, Link, usePage } from '@inertiajs/react';
import { LogOut, Menu, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import FlashMessage from '@/components/flash-message';
import { activeHref, navigationFor, staffRoleLabels } from '@/lib/cms-navigation';
import { cn } from '@/lib/utils';

type CmsLayoutProps = {
    title: string;
    description?: string;
    /** Tombol aksi di kanan judul halaman. */
    actions?: ReactNode;
    children: ReactNode;
};

/**
 * Layout CMS petugas klinik: sidebar sesuai role (Super User, Front Office, Poli MCU) + judul halaman.
 * Sidebar & topbar disembunyikan saat dicetak (slip, invoice, sertifikat).
 */
export default function CmsLayout({ title, description, actions, children }: CmsLayoutProps) {
    const { url, props } = usePage();
    const user = props.auth.cms;
    const role = props.auth.staffRole;
    const groups = navigationFor(role);
    const active = activeHref(groups, url);
    const [isMenuOpen, setIsMenuOpen] = useState(false);

    return (
        <div className="min-h-screen bg-surface lg:flex print:bg-white">
            <Head title={`${title} · CMS`} />
            <FlashMessage />

            {/* Sidebar */}
            <aside
                className={cn(
                    'fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-line bg-white transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 print:hidden',
                    isMenuOpen ? 'translate-x-0' : '-translate-x-full',
                )}
            >
                <div className="flex h-20 shrink-0 items-center justify-between border-b border-line px-5">
                    <Link href="/cms" className="flex items-center">
                        <img src="/images/meidac-logo.png" alt="MEIDAC" className="h-14 w-auto object-contain" />
                    </Link>
                    <button type="button" className="lg:hidden" onClick={() => setIsMenuOpen(false)} aria-label="Tutup menu">
                        <X size={20} />
                    </button>
                </div>

                <nav className="flex-1 space-y-5 overflow-y-auto p-4">
                    {groups.map((group, index) => (
                        <div key={group.title ?? index}>
                            {group.title && (
                                <p className="mb-2 px-3 text-[11px] font-bold tracking-[0.15em] text-slate-400 uppercase">{group.title}</p>
                            )}
                            <div className="space-y-1">
                                {group.items.map(({ href, label, icon: Icon }) => (
                                    <Link
                                        key={href}
                                        href={href}
                                        className={cn(
                                            'flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition',
                                            active === href ? 'bg-primary-soft text-primary' : 'text-slate-600 hover:bg-slate-50',
                                        )}
                                    >
                                        <Icon size={19} />
                                        {label}
                                    </Link>
                                ))}
                            </div>
                        </div>
                    ))}
                </nav>
            </aside>

            {isMenuOpen && <div className="fixed inset-0 z-30 bg-slate-900/30 lg:hidden" onClick={() => setIsMenuOpen(false)} />}

            <div className="min-w-0 flex-1">
                {/* Topbar */}
                <header className="sticky top-0 z-20 flex h-20 items-center justify-between gap-4 border-b border-line bg-white/95 px-5 backdrop-blur-xl sm:px-8 print:hidden">
                    <button type="button" className="lg:hidden" onClick={() => setIsMenuOpen(true)} aria-label="Buka menu">
                        <Menu size={22} />
                    </button>

                    <p className="hidden text-sm font-semibold text-navy lg:block">CMS Klinik Sagraha Husada</p>

                    <div className="flex items-center gap-3">
                        <div className="text-right">
                            <p className="text-sm font-semibold text-navy">{user?.name ?? user?.email ?? 'Petugas'}</p>
                            <p className="text-xs text-slate-500">{role ? staffRoleLabels[role] : 'Role belum dipetakan'}</p>
                        </div>
                        <Link
                            href="/cms/logout"
                            method="post"
                            as="button"
                            className="rounded-xl p-2 text-slate-500 transition hover:bg-red-50 hover:text-red-600"
                            aria-label="Keluar"
                        >
                            <LogOut size={19} />
                        </Link>
                    </div>
                </header>

                <main className="px-5 py-8 sm:px-8 print:p-0">
                    <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between print:hidden">
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-navy">{title}</h1>
                            {description && <p className="mt-1 max-w-3xl text-sm text-slate-500">{description}</p>}
                        </div>
                        {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
                    </div>

                    {children}
                </main>
            </div>
        </div>
    );
}
