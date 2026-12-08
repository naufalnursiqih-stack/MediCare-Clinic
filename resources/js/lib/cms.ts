import type { CmsRole } from '@/types/api';

/** Role yang boleh menambah/mengubah data master (sesuai OpenAPI). */
const MANAGER_ROLES: CmsRole[] = ['SUPER_ADMIN', 'REGISTRATION'];

export function canManage(role?: CmsRole): boolean {
    return !!role && MANAGER_ROLES.includes(role);
}

/** Label role akun backend (ditampilkan di bawah nama petugas). */
export const roleLabels: Record<CmsRole, string> = {
    SUPER_ADMIN: 'Super Admin',
    REGISTRATION: 'Registrasi',
    DOCTOR: 'Dokter',
    FINANCE: 'Keuangan',
    MANAGEMENT: 'Manajemen',
};

/** Label status yang dipakai di seluruh CMS. */
export const statusLabels: Record<string, string> = {
    ACTIVE: 'Aktif',
    INACTIVE: 'Nonaktif',
    DRAFT: 'Draf',
    EXPIRED: 'Kedaluwarsa',
    MOU: 'MOU',
    NON_MOU: 'Non-MOU',
};

/** Class tombol CMS. */
export const buttonClass = {
    primary:
        'inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-navy disabled:cursor-not-allowed disabled:opacity-60',
    secondary:
        'inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60',
    danger:
        'inline-flex items-center justify-center gap-2 rounded-xl border border-red-200 bg-white px-4 py-2.5 text-sm font-semibold text-red-600 transition hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-60',
    link: 'font-semibold text-primary hover:underline',
};
