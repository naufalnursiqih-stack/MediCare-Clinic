/**
 * Menggabungkan class Tailwind dan mengabaikan nilai kosong.
 *
 * @example cn('px-4', isActive && 'bg-primary') // "px-4 bg-primary"
 */
export function cn(...classes: Array<string | false | null | undefined>): string {
    return classes.filter(Boolean).join(' ');
}

/** Menambahkan `?visitId=...` ke URL bila ID kunjungan tersedia. */
export function withVisitId(url: string, visitId?: string | null): string {
    return visitId ? `${url}?visitId=${encodeURIComponent(visitId)}` : url;
}

/** Tanggal hari ini dalam format `YYYY-MM-DD` (zona waktu lokal). */
export function getTodayDate(): string {
    const today = new Date();
    const year = today.getFullYear();
    const month = String(today.getMonth() + 1).padStart(2, '0');
    const day = String(today.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

/** Format tanggal panjang Indonesia, contoh: "01 Desember 2026". */
export function formatLongDate(value?: string): string {
    if (!value) {
        return '-';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(date);
}

/** Format rupiah, contoh: 1250000 → "Rp1.250.000". */
export function formatCurrency(value?: number | string | null): string {
    const amount = Number(value ?? 0);

    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(
        Number.isNaN(amount) ? 0 : amount,
    );
}

/** Format tanggal & jam singkat, contoh: "01 Des 2026 13.05". */
export function formatDateTime(value?: string | null): string {
    if (!value) {
        return '-';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

/**
 * Tanggal lokal `YYYY-MM-DD`, ditambah/dikurangi beberapa hari.
 * (Jangan pakai toISOString(): itu tanggal UTC dan bisa mundur sehari.)
 */
export function localDate(addDays = 0): string {
    const date = new Date();
    date.setDate(date.getDate() + addDays);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}
