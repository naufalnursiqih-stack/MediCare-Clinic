import {
    Building2,
    HeartPulse,
    ClipboardCheck,
    ClipboardList,
    FileSignature,
    FileText,
    Home,
    LayoutDashboard,
    ListOrdered,
    Package,
    ShieldCheck,
    Stethoscope,
    Users,
    Wallet,
    Activity,
    BarChart3,
    History,
    Landmark,
    FileSearch,
    FlaskConical,
    Tags,
    Trash2,
    type LucideIcon,
} from 'lucide-react';

import type { StaffRole } from '@/types/clinic';

/** Menu sidebar; `children` = sub-menu (induknya hanya pembuka/penutup, bukan tautan). */
export type NavItem = { href: string; label: string; icon: LucideIcon; children?: NavItem[] };
export type NavGroup = { title: string | null; items: NavItem[] };

/** Label role tampilan CMS. Admin Klinik diganti Super User. */
export const staffRoleLabels: Record<StaffRole, string> = {
    super_user: 'Super User',
    front_office: 'Front Office',
    poli_mcu: 'Poli MCU',
    finance: 'Finance Klinik',
    nakes_penunjang: 'Nakes Penunjang',
    dokter_pembaca: 'Dokter Pembaca',
};

/** Unit penunjang: dasbor Nakes (unggah/isi hasil) & Dokter Pembaca (baca hasil). */
const unitNurse: NavItem = { href: '/cms/unit/nakes', label: 'Dasbor Nakes Unit', icon: FlaskConical };
const unitReading: NavItem = { href: '/cms/unit/baca', label: 'Baca Hasil Unit', icon: FileSearch };

/** Monitoring stasiun dapat dibuka semua role (hanya Poli MCU yang mencatat hasil). */
const monitoring: NavItem = { href: '/cms/poli-mcu/monitoring', label: 'Monitoring Stasiun', icon: Activity };

/** Billing (Perusahaan & Pasien): Front Office & Finance. */
const billing: NavItem = {
    href: '/cms/front-office/billing',
    label: 'Billing',
    icon: Wallet,
    children: [
        { href: '/cms/front-office/billing', label: 'Perusahaan', icon: Building2 },
        { href: '/cms/front-office/billing/pasien', label: 'Pasien', icon: Users },
    ],
};

/** Menu Front Office (file role: Registrasi, Penentuan Paket, Antrian & Routing, Billing). Rombongan MCU disembunyikan. */
const frontOffice: NavItem[] = [
    { href: '/cms/front-office', label: 'Beranda Front Office', icon: Home },
    { href: '/cms/front-office/pendaftaran', label: 'Pendaftaran', icon: ClipboardCheck },
    { href: '/cms/front-office/antrian', label: 'Antrian & Routing', icon: ListOrdered },
    billing,
];

/** Menu Poli MCU (file role: Triage, Anamnesa, Fisik, Monitoring Stasiun, Resume & Fit to Work). */
const poliMcu: NavItem[] = [
    { href: '/cms/poli-mcu', label: 'Beranda Poli MCU', icon: Home },
    { href: '/cms/poli-mcu/pemeriksaan', label: 'Pemeriksaan', icon: Stethoscope },
    monitoring,
    { href: '/cms/poli-mcu/resume', label: 'Resume & Fit to Work', icon: ShieldCheck },
    { href: '/cms/poli-mcu/riwayat', label: 'Riwayat MCU', icon: History },
];

/** Menu Poli Umum: dokter yang sama (role Poli MCU) memeriksa pasien Pelayanan Umum. */
const poliUmum: NavItem[] = [{ href: '/cms/poli-umum', label: 'Antrean Poli Umum', icon: HeartPulse }];

const patients: NavItem = { href: '/cms/patients', label: 'Pasien', icon: Users };

/** Menu Finance Klinik: keuangan, piutang, laporan, harga & tarif beserta riwayatnya. */
const finance: NavItem[] = [
    { href: '/cms/finance/piutang', label: 'Piutang Perusahaan', icon: Landmark },
    { href: '/cms/finance/laporan', label: 'Laporan Pendapatan', icon: BarChart3 },
    { href: '/cms/finance/harga', label: 'Harga & Tarif', icon: Tags },
    { href: '/cms/finance/riwayat-harga', label: 'Riwayat Perubahan Harga', icon: History },
];

/** Data master & pengaturan, khusus Super User. */
const masterData: NavItem[] = [
    patients,
    { href: '/cms/companies', label: 'Perusahaan', icon: Building2 },
    { href: '/cms/mcu-packages', label: 'Paket MCU', icon: Package },
    { href: '/cms/examinations', label: 'Item Pemeriksaan', icon: ClipboardList },
    { href: '/cms/consent', label: 'Master Consent', icon: FileSignature },
    { href: '/cms/sampah-pasien', label: 'Sampah Pasien', icon: Trash2 },
    { href: '/cms/peta-role', label: 'Peta Role', icon: FileText },
];

/** Susunan menu sidebar menurut role. */
export function navigationFor(role: StaffRole | null): NavGroup[] {
    switch (role) {
        case 'front_office':
            return [
                { title: null, items: [...frontOffice, monitoring, patients] },
                // FO-5: FO bisa menambah perusahaan dan membuat paket.
                {
                    title: 'Data Master',
                    items: [
                        { href: '/cms/companies', label: 'Daftar Perusahaan', icon: Building2 },
                        { href: '/cms/mcu-packages', label: 'Paket MCU', icon: Package },
                    ],
                },
            ];
        case 'finance':
            return [
                { title: null, items: [{ href: '/cms/finance', label: 'Beranda Finance', icon: Home }, billing, monitoring] },
                { title: 'Keuangan', items: finance },
            ];
        case 'poli_mcu':
            return [
                { title: 'Poli MCU', items: poliMcu },
                { title: 'Poli Umum', items: poliUmum },
                { title: null, items: [patients] },
            ];
        case 'nakes_penunjang':
            return [{ title: 'Unit Penunjang', items: [unitNurse, monitoring] }];
        case 'dokter_pembaca':
            return [{ title: 'Unit Penunjang', items: [unitReading, monitoring] }];
        case 'super_user':
            return [
                { title: null, items: [{ href: '/cms', label: 'Dashboard', icon: LayoutDashboard }] },
                { title: 'Front Office', items: frontOffice },
                { title: 'Poli MCU', items: poliMcu },
                { title: 'Poli Umum', items: poliUmum },
                { title: 'Unit Penunjang', items: [unitNurse, unitReading] },
                { title: 'Finance', items: [{ href: '/cms/finance', label: 'Beranda Finance', icon: Home }, ...finance] },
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
        .flatMap((group) => group.items.flatMap((item) => item.children ?? [item]))
        .filter((item) => path === item.href || path.startsWith(`${item.href}/`))
        .sort((a, b) => b.href.length - a.href.length);

    return matches[0]?.href ?? null;
}
