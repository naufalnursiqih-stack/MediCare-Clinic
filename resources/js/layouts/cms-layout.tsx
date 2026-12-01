import { Head, Link, usePage } from '@inertiajs/react';
import {
    Building2,
    ClipboardList,
    LayoutDashboard,
    LogOut,
    Menu,
    Package,
    Users,
    X,
    type LucideIcon,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';

import FlashMessage from '@/components/flash-message';
import { roleLabels } from '@/lib/cms';
import { cn } from '@/lib/utils';

type NavItem = { href: string; label: string; icon: LucideIcon };

const navItems: NavItem[] = [
    { href: '/cms', label: 'Dashboard', icon: LayoutDashboard },
    { href: '/cms/patients', label: 'Pasien', icon: Users },
    { href: '/cms/companies', label: 'Perusahaan', icon: Building2 },
    { href: '/cms/mcu-packages', label: 'Paket MCU', icon: Package },
    { href: '/cms/examinations', label: 'Item Pemeriksaan', icon: ClipboardList },
];

type CmsLayoutProps = {
    title: string;
    description?: string;
    /** Tombol aksi di kanan judul halaman. */
    actions?: ReactNode;
    children: ReactNode;
};

/** Layout CMS petugas klinik: sidebar navigasi + judul halaman. */
export default function CmsLayout({ title, description, actions, children }: CmsLayoutProps) {
    const { url, props } = usePage();
    const user = props.auth.cms;
    const [isMenuOpen, setIsMenuOpen] = useState(false);

    const isActive = (href: string) => (href === '/cms' ? url === '/cms' : url.startsWith(href));

    return (
        <div className="min-h-screen bg-surface lg:flex">
            <Head title={`${title} · CMS`} />
            <FlashMessage />

            {/* Sidebar */}
            <aside
                className={cn(
                    'fixed inset-y-0 left-0 z-40 w-64 border-r border-line bg-white transition-transform lg:static lg:translate-x-0',
                    isMenuOpen ? 'translate-x-0' : '-translate-x-full',
                )}
            >
                <div className="flex h-20 items-center justify-between border-b border-line px-5">
                    <Link href="/cms" className="flex items-center">
                        <img src="/images/meidac-logo.png" alt="MEIDAC" className="h-14 w-auto object-contain" />
                    </Link>
                    <button type="button" className="lg:hidden" onClick={() => setIsMenuOpen(false)} aria-label="Tutup menu">
                        <X size={20} />
                    </button>
                </div>

                <nav className="space-y-1 p-4">
                    {navItems.map(({ href, label, icon: Icon }) => (
                        <Link
                            key={href}
                            href={href}
                            className={cn(
                                'flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition',
                                isActive(href) ? 'bg-primary-soft text-primary' : 'text-slate-600 hover:bg-slate-50',
                            )}
                        >
                            <Icon size={19} />
                            {label}
                        </Link>
                    ))}
                </nav>
            </aside>

            {isMenuOpen && (
                <div className="fixed inset-0 z-30 bg-slate-900/30 lg:hidden" onClick={() => setIsMenuOpen(false)} />
            )}

            <div className="min-w-0 flex-1">
                {/* Topbar */}
                <header className="sticky top-0 z-20 flex h-20 items-center justify-between gap-4 border-b border-line bg-white/95 px-5 backdrop-blur-xl sm:px-8">
                    <button type="button" className="lg:hidden" onClick={() => setIsMenuOpen(true)} aria-label="Buka menu">
                        <Menu size={22} />
                    </button>

                    <p className="hidden text-sm font-semibold text-navy lg:block">CMS Klinik Sagraha Husada</p>

                    <div className="flex items-center gap-3">
                        <div className="text-right">
                            <p className="text-sm font-semibold text-navy">{user?.name ?? user?.email ?? 'Petugas'}</p>
                            <p className="text-xs text-slate-500">{user?.role ? roleLabels[user.role] : '-'}</p>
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

                <main className="px-5 py-8 sm:px-8">
                    <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-navy">{title}</h1>
                            {description && <p className="mt-1 text-sm text-slate-500">{description}</p>}
                        </div>
                        {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
                    </div>

                    {children}
                </main>
            </div>
        </div>
    );
}
