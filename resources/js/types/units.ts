import type { ResultFlag, StationStatus, WorkArea } from '@/types/clinic';

/** Kolom isian nakes per unit (dari UnitResultForms). */
export type UnitField = {
    key: string;
    label: string;
    type: 'number' | 'select' | 'text';
    unit?: string;
    options?: string[];
    required: boolean;
    group?: string;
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
    busyAt: string | null;
    visit: {
        id: string;
        visitDate: string;
        queueNumber: string | null;
        patientName: string | null;
        medicalRecordNumber: string | null;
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
export type LabItem = { name: string; unit: string | null; reference: string | null; value: string; flag: string; manual?: boolean };

/** Isian nakes: angka/pilihan per kolom, atau daftar item lab. */
export type UnitMeasurements = Record<string, string | number | null | LabItem[]>;
