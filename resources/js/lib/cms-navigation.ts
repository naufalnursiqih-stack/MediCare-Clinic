import {
    Building2,
    HeartPulse,
    ClipboardCheck,
    ClipboardList,
    FileText,
    Home,
    LayoutDashboard,
    ListOrdered,
    Package,
    ShieldCheck,
    Stethoscope,
    Users,
    UsersRound,
    Wallet,
    Activity,
    type LucideIcon,
} from 'lucide-react';

import type { StaffRole } from '@/types/clinic';

export type NavItem = { href: string; label: string; icon: LucideIcon };
export type NavGroup = { title: string | null; items: NavItem[] };

/** Label role tampilan CMS. Admin Klinik diganti Super User. */
export const staffRoleLabels: Record<StaffRole, string> = {
    super_user: 'Super User',
    front_office: 'Front Office',
    poli_mcu: 'Poli MCU',
};

/** Menu Front Office (file role: Registrasi, Penentuan Paket, Antrian & Routing, Billing). */
const frontOffice: NavItem[] = [
    { href: '/cms/front-office', label: 'Beranda Front Office', icon: Home },
    { href: '/cms/front-office/pendaftaran', label: 'Pendaftaran', icon: ClipboardCheck },
    { href: '/cms/front-office/rombongan', label: 'Rombongan MCU', icon: UsersRound },
    { href: '/cms/front-office/antrian', label: 'Antrian & Routing', icon: ListOrdered },
    { href: '/cms/front-office/billing', label: 'Billing Perusahaan', icon: Wallet },
];

/** Menu Poli MCU (file role: Triage, Anamnesa, Fisik, Monitoring Stasiun, Resume & Fit to Work). */
const poliMcu: NavItem[] = [
    { href: '/cms/poli-mcu', label: 'Beranda Poli MCU', icon: Home },
    { href: '/cms/poli-mcu/pemeriksaan', label: 'Pemeriksaan', icon: Stethoscope },
    { href: '/cms/poli-mcu/monitoring', label: 'Monitoring Stasiun', icon: Activity },
    { href: '/cms/poli-mcu/resume', label: 'Resume & Fit to Work', icon: ShieldCheck },
];

/** Menu Poli Umum: dokter yang sama (role Poli MCU) memeriksa pasien Pelayanan Umum. */
const poliUmum: NavItem[] = [{ href: '/cms/poli-umum', label: 'Antrean Poli Umum', icon: HeartPulse }];

const patients: NavItem = { href: '/cms/patients', label: 'Pasien', icon: Users };

/** Data master & pengaturan, khusus Super User. */
const masterData: NavItem[] = [
    patients,
    { href: '/cms/companies', label: 'Perusahaan', icon: Building2 },
    { href: '/cms/mcu-packages', label: 'Paket MCU', icon: Package },
    { href: '/cms/examinations', label: 'Item Pemeriksaan', icon: ClipboardList },
    { href: '/cms/peta-role', label: 'Peta Role', icon: FileText },
];

/** Susunan menu sidebar menurut role. */
export function navigationFor(role: StaffRole | null): NavGroup[] {
    switch (role) {
        case 'front_office':
            return [{ title: null, items: [...frontOffice, patients] }];
        case 'poli_mcu':
            return [
                { title: 'Poli MCU', items: poliMcu },
                { title: 'Poli Umum', items: poliUmum },
                { title: null, items: [patients] },
            ];
        case 'super_user':
            return [
                { title: null, items: [{ href: '/cms', label: 'Dashboard', icon: LayoutDashboard }] },
                { title: 'Front Office', items: frontOffice },
                { title: 'Poli MCU', items: poliMcu },
                { title: 'Poli Umum', items: poliUmum },
                { title: 'Data Master', items: masterData },
            ];
        default:
            return [];
    }
}

/** Menu aktif = href terpanjang yang menjadi awalan URL saat ini. */
export function activeHref(groups: NavGroup[], url: string): string | null {
    const path = url.split('?')[0];
    const matches = groups
        .flatMap((group) => group.items)
        .filter((item) => path === item.href || path.startsWith(`${item.href}/`))
        .sort((a, b) => b.href.length - a.href.length);

    return matches[0]?.href ?? null;
}
