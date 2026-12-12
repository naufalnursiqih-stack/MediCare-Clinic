import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronDown, LogOut, Menu, X } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';

import FlashMessage from '@/components/flash-message';
import { activeHref, navigationFor, staffRoleLabels, type NavItem } from '@/lib/cms-navigation';
import { cn } from '@/lib/utils';

/** Sidebar memeriksa data baru (titik merah) secara berkala. */
const BADGE_REFRESH_MS = 15000;

/**
 * Menu yang punya data baru sejak terakhir dibuka petugas. Diambil ulang setiap pindah halaman
 * dan setiap 15 detik, tanpa memuat ulang halaman.
 */
function useNavBadges(url: string): Record<string, boolean> {
    const [badges, setBadges] = useState<Record<string, boolean>>({});

    useEffect(() => {
        let isCancelled = false;

        const load = () =>
            fetch('/cms/nav-badges', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((response) => (response.ok ? response.json() : null))
                .then((data: { badges?: Record<string, boolean> } | null) => {
                    if (!isCancelled && data?.badges) setBadges(data.badges);
                })
                .catch(() => {});

        load();
        const timer = window.setInterval(load, BADGE_REFRESH_MS);

        return () => {
            isCancelled = true;
            window.clearInterval(timer);
        };
    }, [url]);

    return badges;
}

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
    const badges = useNavBadges(url);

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
                                {group.items.map((item) =>
                                    item.children ? (
                                        <NavSubmenu key={item.href} item={item} active={active} badges={badges} />
                                    ) : (
                                        <NavLink key={item.href} item={item} isActive={active === item.href} hasBadge={badges[item.href]} />
                                    ),
                                )}
                            </div>
                        </div>
                    ))}
                </nav>
            </aside>

            {isMenuOpen && <div className="fixed inset-0 z-30 bg-slate-900/30 lg:hidden" onClick={() => setIsMenuOpen(false)} />}

            <div className="min-w-0 flex-1">
                {/* Topbar */}
                <header className="sticky top-0 z-20 flex h-14 items-center justify-between gap-3 border-b border-line bg-white/95 px-4 backdrop-blur-xl sm:h-20 sm:gap-4 sm:px-8 print:hidden">
                    <button type="button" className="relative lg:hidden" onClick={() => setIsMenuOpen(true)} aria-label="Buka menu">
                        <Menu size={22} />
                        {groups.some((group) => group.items.flatMap((item) => item.children ?? [item]).some(({ href }) => badges[href] && href !== active)) && (
                            <span className="absolute -top-0.5 -right-0.5 h-2.5 w-2.5 rounded-full bg-red-500 ring-2 ring-white" />
                        )}
                    </button>

                    <p className="hidden text-sm font-semibold text-navy lg:block">CMS Klinik Klinika Medika Utama</p>

                    <div className="flex items-center gap-3">
                        <div className="min-w-0 text-right">
                            <p className="truncate text-sm font-semibold text-navy">{user?.name ?? user?.email ?? 'Petugas'}</p>
                            <p className="truncate text-[11px] text-slate-500 sm:text-xs">{role ? staffRoleLabels[role] : 'Role belum dipetakan'}</p>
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

                <main className="px-3 py-4 sm:px-8 sm:py-8 print:p-0">
                    <div className="mb-4 flex flex-col gap-3 sm:mb-6 sm:flex-row sm:items-end sm:justify-between sm:gap-4 print:hidden">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-navy sm:text-2xl">{title}</h1>
                            {description && <p className="mt-1 line-clamp-2 max-w-3xl text-xs text-slate-500 sm:line-clamp-none sm:text-sm">{description}</p>}
                        </div>
                        {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
                    </div>

                    {children}
                </main>
            </div>
        </div>
    );
}

function BadgeDot() {
    return (
        <span className="relative flex h-2.5 w-2.5" title="Ada data baru">
            <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-400 opacity-60" />
            <span className="relative inline-flex h-2.5 w-2.5 rounded-full bg-red-500" />
        </span>
    );
}

function NavLink({ item: { href, label, icon: Icon }, isActive, hasBadge, isNested = false }: { item: NavItem; isActive: boolean; hasBadge?: boolean; isNested?: boolean }) {
    return (
        <Link
            href={href}
            className={cn(
                'flex items-center gap-3 rounded-xl px-3 text-sm font-medium transition',
                isNested ? 'py-2' : 'py-2.5',
                isActive ? 'bg-primary-soft text-primary' : 'text-slate-600 hover:bg-slate-50',
            )}
        >
            <Icon size={isNested ? 16 : 19} />
            <span className="flex-1">{label}</span>
            {hasBadge && !isActive && <BadgeDot />}
        </Link>
    );
}

/** Menu bersub-menu (mis. Billing → Perusahaan, Pasien); otomatis terbuka bila salah satu sub-menunya aktif. */
function NavSubmenu({ item: { label, icon: Icon, children = [] }, active, badges }: { item: NavItem; active: string | null; badges: Record<string, boolean> }) {
    const hasActiveChild = children.some((child) => child.href === active);
    const [isOpen, setIsOpen] = useState(hasActiveChild);
    const hasBadge = children.some((child) => badges[child.href] && child.href !== active);

    return (
        <div>
            <button
                type="button"
                onClick={() => setIsOpen(!isOpen)}
                aria-expanded={isOpen}
                className={cn(
                    'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition',
                    hasActiveChild ? 'text-primary' : 'text-slate-600 hover:bg-slate-50',
                )}
            >
                <Icon size={19} />
                <span className="flex-1 text-left">{label}</span>
                {hasBadge && !isOpen && <BadgeDot />}
                <ChevronDown size={16} className={cn('transition-transform', isOpen && 'rotate-180')} />
            </button>
            {isOpen && (
                <div className="mt-1 ml-5 space-y-1 border-l border-line pl-3">
                    {children.map((child) => (
                        <NavLink key={child.href} item={child} isActive={active === child.href} hasBadge={badges[child.href]} isNested />
                    ))}
                </div>
            )}
        </div>
    );
}
