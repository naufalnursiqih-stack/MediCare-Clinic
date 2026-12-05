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

/** Pilihan pasien pada setiap dokumen persetujuan. */
export type ConsentDecision = 'AGREE' | 'DISAGREE';

/** Kunci dokumen persetujuan, sama dengan segmen URL `/consent/{document}`. */
export type ConsentDocumentKey = 'mcu' | 'hiv' | 'narkoba' | 'umum';

/** Isi satu dokumen persetujuan. */
export type ConsentDocumentContent = {
    key: ConsentDocumentKey;
    /** Label urutan dokumen, contoh: "DOKUMEN PERSETUJUAN 1". */
    label: string;
    /** Judul pada halaman baca dokumen. */
    pageTitle: string;
    /** Judul di dalam kartu dokumen pada halaman baca. */
    documentTitle: string;
    /** Judul pada surat persetujuan (preview). Default: `documentTitle`. */
    letterTitle?: string;
    /** Judul singkat pada daftar & ringkasan persetujuan. */
    shortTitle: string;
    /** Deskripsi pada kartu pilihan persetujuan. */
    summary: string;
    /** Kalimat pengantar di bawah judul halaman. */
    intro: string;
    /** Paragraf pembuka sebelum butir pernyataan (opsional). */
    preamble?: string;
    /** Isi utama dokumen. */
    clauses: string[];
    /** Apakah `clauses` ditampilkan sebagai daftar bernomor. */
    numbered: boolean;
    /** Paragraf penutup (opsional). */
    closing?: string;
    /** Catatan pada kotak informasi biru di akhir dokumen. */
    note: string;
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
