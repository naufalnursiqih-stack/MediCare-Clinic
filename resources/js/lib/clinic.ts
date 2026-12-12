import type { FitStatus, ResultFlag, StationStatus, VisitPurpose, WorkArea } from '@/types/clinic';

export const genderLabel = (gender?: string | null) => (gender === 'L' ? 'Laki-laki' : gender === 'P' ? 'Perempuan' : '-');

export const workAreaLabel = (area?: WorkArea | string | null) => (area === 'UNDERGROUND' ? 'Underground' : area === 'SURFACE' ? 'Surface' : '-');

export const fitLabels: Record<FitStatus, string> = {
    FIT: 'Fit',
    FIT_WITH_NOTE: 'Fit with Note',
    TEMPORARY_UNFIT: 'Temporary Unfit',
    UNFIT: 'Unfit',
};

export const fitColors: Record<FitStatus, string> = {
    FIT: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    FIT_WITH_NOTE: 'bg-amber-50 text-amber-700 border-amber-200',
    TEMPORARY_UNFIT: 'bg-orange-50 text-orange-700 border-orange-200',
    UNFIT: 'bg-red-50 text-red-700 border-red-200',
};

export const flagLabels: Record<ResultFlag, string> = {
    NORMAL: 'Normal',
    ATTENTION: 'Perhatian',
    CRITICAL: 'Perlu tindak lanjut',
};

export const stationStatusLabels: Record<StationStatus, string> = {
    WAITING: 'Menunggu',
    CALLED: 'Dipanggil',
    IN_PROGRESS: 'Sedang diperiksa',
    SAMPLE_TAKEN: 'Sampel diambil · menunggu hasil',
    AWAITING_READING: 'Menunggu bacaan dokter',
    DONE: 'Selesai',
    NOT_PERFORMED: 'Tidak dilakukan',
};

export const purposeShort: Record<VisitPurpose, string> = {
    MCU: 'MCU',
    GENERAL: 'Umum',
    CONTROL: 'Kontrol',
};

/** Kategori IMT (kriteria Asia-Pasifik), dihitung langsung saat dokter mengetik. */
export function bmiCategory(bmi: number): { label: string; tone: 'good' | 'warn' | 'crit' } {
    if (bmi < 18.5) return { label: 'Berat badan kurang', tone: 'warn' };
    if (bmi < 23) return { label: 'Normal', tone: 'good' };
    if (bmi < 25) return { label: 'Berat badan lebih', tone: 'warn' };
    if (bmi < 30) return { label: 'Obesitas I', tone: 'warn' };
    return { label: 'Obesitas II', tone: 'crit' };
}

/** Kategori tekanan darah. */
export function bloodPressureCategory(systolic: number, diastolic: number): { label: string; tone: 'good' | 'warn' | 'crit' } {
    if (systolic >= 160 || diastolic >= 100) return { label: 'Hipertensi derajat 2', tone: 'crit' };
    if (systolic >= 140 || diastolic >= 90) return { label: 'Hipertensi derajat 1', tone: 'warn' };
    if (systolic >= 120 || diastolic >= 80) return { label: 'Prahipertensi', tone: 'warn' };
    return { label: 'Normal', tone: 'good' };
}

/** Batas lingkar perut obesitas sentral (cm). */
export const waistLimit = (gender?: string | null) => (gender === 'P' ? 80 : 90);

/** Membaca tanggal lahir & jenis kelamin dari 16 digit NIK (tanggal + 40 = perempuan). */
export function parseNik(nik: string): { gender: 'L' | 'P'; birthDate: Date } | null {
    if (!/^\d{16}$/.test(nik)) return null;

    let day = Number(nik.slice(6, 8));
    const month = Number(nik.slice(8, 10));
    const year = Number(nik.slice(10, 12));
    const gender = day > 40 ? 'P' : 'L';
    if (day > 40) day -= 40;

    const fullYear = year > new Date().getFullYear() % 100 ? 1900 + year : 2000 + year;
    const date = new Date(fullYear, month - 1, day);

    return date.getMonth() === month - 1 && date.getDate() === day ? { gender, birthDate: date } : null;
}

/** Angka → kalimat rupiah untuk invoice, contoh: 1250000 → "Satu juta dua ratus lima puluh ribu rupiah". */
export function rupiahInWords(value: number): string {
    const words = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    const spell = (n: number): string => {
        if (n < 12) return words[n];
        if (n < 20) return `${spell(n - 10)} belas`;
        if (n < 100) return `${spell(Math.floor(n / 10))} puluh ${spell(n % 10)}`;
        if (n < 200) return `seratus ${spell(n - 100)}`;
        if (n < 1000) return `${spell(Math.floor(n / 100))} ratus ${spell(n % 100)}`;
        if (n < 2000) return `seribu ${spell(n - 1000)}`;
        if (n < 1e6) return `${spell(Math.floor(n / 1000))} ribu ${spell(n % 1000)}`;
        if (n < 1e9) return `${spell(Math.floor(n / 1e6))} juta ${spell(n % 1e6)}`;
        return `${spell(Math.floor(n / 1e9))} miliar ${spell(n % 1e9)}`;
    };

    const text = `${spell(Math.floor(value))} rupiah`.replace(/\s+/g, ' ').trim();

    return value === 0 ? 'Nol rupiah' : text.charAt(0).toUpperCase() + text.slice(1);
}

/** Periode `YYYY-MM` → "Desember 2026". */
export function formatPeriod(period: string): string {
    const [year, month] = period.split('-').map(Number);

    return new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(new Date(year, month - 1, 1));
}

/** Link WhatsApp dengan pesan terisi (nomor 08… diubah ke 628…). */
export function whatsappLink(phone: string | null, message: string): string | null {
    const digits = (phone ?? '').replace(/\D/g, '');
    if (!digits) return null;

    const international = digits.startsWith('0') ? `62${digits.slice(1)}` : digits;

    return `https://wa.me/${international}?text=${encodeURIComponent(message)}`;
}

/** Jam dari tanggal ISO, contoh: "08:42". */
export function formatTime(value?: string | null): string {
    if (!value) return '-';

    return new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit' }).format(new Date(value)).replace('.', ':');
}

/** Lama menunggu sejak waktu tertentu, contoh: "1 j 12 m". */
export function durationSince(value?: string | null): string {
    if (!value) return '-';

    const minutes = Math.max(0, Math.round((Date.now() - new Date(value).getTime()) / 60000));

    return minutes >= 60 ? `${Math.floor(minutes / 60)} j ${minutes % 60} m` : `${minutes} m`;
}
