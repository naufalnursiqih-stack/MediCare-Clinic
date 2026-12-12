import type { ResultFlag, StationStatus, WorkArea } from '@/types/clinic';

/** Kolom isian nakes per unit (dari UnitResultForms). */
export type UnitField = {
    key: string;
    label: string;
    /** choice = tombol besar yang tinggal disentuh (form Visus dari HP). */
    type: 'number' | 'select' | 'text' | 'choice';
    unit?: string;
    options?: string[];
    required: boolean;
    group?: string;
    /** Kolom hanya tampil bila kolom lain bernilai tertentu, mis. ['glasses', 'Ya']. */
    showWhen?: [string, string];
};

export type UnitConclusion = { value: string; label: string; flag: ResultFlag };

export type UnitSchema = {
    code: string;
    label: string;
    short: string;
    unit: string;
    readByDoctor: boolean;
    requiresAttachment: boolean;
    fields: UnitField[];
    conclusions: UnitConclusion[];
    /** Isian bacaan dokter berupa teks (mis. Audiometri: Auris Dextra & Sinistra). */
    readingFields?: { key: string; label: string }[];
};

/** Satu pekerjaan di dasbor unit: stasiun pasien + ringkasan kunjungan. */
export type UnitWorkItem = {
    id: number;
    code: string;
    label: string;
    short: string;
    unit: string;
    status: StationStatus;
    flag: ResultFlag | null;
    result: string | null;
    performedBy: string | null;
    submittedAt: string | null;
    readBy: string | null;
    readAt: string | null;
    startedAt: string | null;
    finishedAt: string | null;
    attachmentsCount: number;
    /** Stasiun lain tempat pasien sedang diperiksa; belum bisa dipanggil di unit ini. */
    /** Alasan belum bisa dipanggil (sedang di unit lain, menunggu lab, jeda treadmill, didahulukan ke treadmill). */
    busyAt: string | null;
    /** Peringatan tekanan darah (treadmill). */
    alert?: string | null;
    calledAt?: string | null;
    /** No. Lab / No. Radiologi, contoh LAB-2612100001. */
    documentNumber?: string | null;
    notPerformedReason?: string | null;
    followUpPlan?: 'SUSULAN' | 'RUJUKAN' | 'TIDAK_ADA' | null;
    visit: {
        id: string;
        visitDate: string;
        queueNumber: string | null;
        patientName: string | null;
        medicalRecordNumber: string | null;
        nik?: string | null;
        birthDate?: string | null;
        gender: string | null;
        age: number | null;
        companyName: string | null;
        jobPosition: string | null;
        workArea: WorkArea | null;
        packageName: string | null;
    };
};

export type StationAttachment = {
    id: number;
    fileName: string;
    mimeType: string;
    size: number;
    isImage: boolean;
    url: string;
    uploadedBy: string | null;
};

/** Item lab; `manual` = ditambahkan nakes (nama, satuan & rujukan bisa diketik). */
export type LabItem = { name: string; unit: string | null; reference: string | null; category?: string | null; value: string; flag: string; manual?: boolean };

/** Isian nakes: angka/pilihan per kolom, atau daftar item lab. */
export type UnitMeasurements = Record<string, string | number | null | LabItem[]>;

/** Satu revisi hasil stasiun (alasan wajib; isi lama tersimpan). */
export type StationRevisionRow = {
    id: number;
    role: 'NURSE' | 'DOCTOR';
    reason: string;
    revisedBy: string | null;
    revisedAt: string;
    previousResult: string | null;
    /** Nama pemeriksaan (di halaman resume). */
    station?: string | null;
};
