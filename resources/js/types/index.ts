import type { LucideIcon } from 'lucide-react';

/** Data wilayah dari API wilayah Indonesia (provinsi, kab/kota, kecamatan, desa). */
export type Region = {
    id: string;
    name: string;
};

/** Warna aksen kartu layanan. */
export type ServiceColor = 'blue' | 'turquoise';

/** Satu kategori layanan pada halaman MCU / Layanan Umum. */
export type ServiceCategory = {
    title: string;
    description: string;
    icon: LucideIcon;
    color: ServiceColor;
    services: string[];
    availability?: string;
};

/** Persetujuan pasien: semua dokumen wajib disetujui (keputusan diskusi A1). */
export type ConsentDecision = 'AGREE';

/** Kode dokumen dari Master Consent, sama dengan segmen URL `/consent/{document}` (mcu, hiv, narkoba, umum, pelepasan, ...). */
export type ConsentDocumentKey = string;

/** Isi satu dokumen persetujuan (versi yang berlaku dari Master Consent). */
export type ConsentDocumentContent = {
    key: ConsentDocumentKey;
    /** ID & versi Master Consent yang ditandatangani. */
    templateId: number;
    version: number;
    required: boolean;
    /** EVERY_VISIT = setiap kunjungan, YEARLY = sekali setahun. */
    frequency: 'EVERY_VISIT' | 'YEARLY';
    /** Label urutan dokumen, contoh: "DOKUMEN PERSETUJUAN 1". */
    label: string;
    /** Judul pada halaman baca dokumen. */
    pageTitle: string;
    /** Judul di dalam kartu dokumen pada halaman baca. */
    documentTitle: string;
    /** Judul pada surat persetujuan (preview). Default: `documentTitle`. */
    letterTitle?: string | null;
    /** Judul singkat pada daftar & ringkasan persetujuan. */
    shortTitle: string;
    /** Deskripsi pada kartu persetujuan. */
    summary: string;
    /** Kalimat pengantar di bawah judul halaman. */
    intro: string;
    /** Paragraf pembuka sebelum butir pernyataan (opsional). */
    preamble?: string | null;
    /** Isi utama dokumen. */
    clauses: string[];
    /** Apakah `clauses` ditampilkan sebagai daftar bernomor. */
    numbered: boolean;
    /** Paragraf penutup (opsional). */
    closing?: string | null;
    /** Catatan pada kotak informasi biru di akhir dokumen. */
    note?: string | null;
};

/** Data pasien yang dicetak pada surat persetujuan. */
export type PatientData = {
    fullName: string;
    nik: string;
    birthPlace?: string;
    birthDate?: string;
    gender?: string;
    address?: string;
    companyName?: string;
    position?: string;
};
