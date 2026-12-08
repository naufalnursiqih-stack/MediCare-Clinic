import { usePage } from '@inertiajs/react';

/** Menerbitkan invoice & mencatat pelunasan perusahaan khusus Finance (dan Super User); Front Office hanya melihat. */
export function useCanManageInvoices(): boolean {
    const role = usePage().props.auth.staffRole;

    return role === 'finance' || role === 'super_user';
}
