import type { CmsUser, PatientSessionUser } from '@/types/api';
import type { StaffRole, UnitAccess } from '@/types/clinic';

/**
 * Props bersama yang dikirim HandleInertiaRequests ke semua halaman,
 * serta bentuk flash data (Inertia::flash di controller).
 */
declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            auth: {
                patient: PatientSessionUser | null;
                cms: CmsUser | null;
                /** Role tampilan CMS hasil pemetaan role backend (null bila belum dipetakan). */
                staffRole: StaffRole | null;
                /** Penempatan unit penunjang (null bila belum login CMS). */
                unitAccess: UnitAccess | null;
            };
        };
        flashDataType: {
            success?: string;
            error?: string;
            registration?: {
                message: string;
                verificationUrl: string | null;
                name?: string;
                /** Didaftarkan petugas FO: lanjut ke Pendaftaran FO dengan pasien ini. */
                frontOfficeUrl?: string | null;
            };
            /** Baris file rombongan yang dilewati saat impor. */
            skippedRows?: { row: number; nik: string; name: string; reason: string }[];
        };
    }
}
