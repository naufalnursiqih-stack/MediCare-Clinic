import type { CmsUser, PatientSessionUser } from '@/types/api';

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
            };
        };
        flashDataType: {
            success?: string;
            error?: string;
            registration?: {
                message: string;
                verificationUrl: string | null;
            };
        };
    }
}
