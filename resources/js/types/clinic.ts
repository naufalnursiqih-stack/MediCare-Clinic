/**
 * Data klinik yang disimpan di aplikasi ini (kunjungan, stasiun, Fit to Work, rombongan, invoice).
 * Bentuknya mengikuti App\Http\Resources\VisitResource dan controller Front Office / Poli MCU.
 */

export type StaffRole = 'super_user' | 'front_office' | 'poli_mcu' | 'finance' | 'nakes_penunjang' | 'dokter_pembaca';

export type VisitPurpose = 'MCU' | 'GENERAL' | 'CONTROL';
export type VisitStatus = 'WAITING_CONSENT' | 'CONSENT_QUESTION' | 'WAITING_REGISTRATION' | 'WAITING' | 'IN_PROGRESS' | 'DONE' | 'CANCELLED' | 'EXPIRED';
export type PendingFollowUp = { station: string; reason: string | null; plan: 'SUSULAN' | 'RUJUKAN' };

export type StationStatus = 'WAITING' | 'CALLED' | 'IN_PROGRESS' | 'SAMPLE_TAKEN' | 'AWAITING_READING' | 'DONE' | 'NOT_PERFORMED';

/** Penempatan unit penunjang petugas yang login (Super User: semua unit). */
export type UnitAccess = {
    position: 'NAKES' | 'DOKTER' | null;
    stations: string[];
    canNurse: boolean;
    canRead: boolean;
};
export type ResultFlag = 'NORMAL' | 'ATTENTION' | 'CRITICAL';
export type FitStatus = 'FIT' | 'FIT_WITH_NOTE' | 'TEMPORARY_UNFIT' | 'UNFIT';
export type WorkArea = 'SURFACE' | 'UNDERGROUND';

export type VisitStation = {
    id: number;
    code: string;
    label: string;
    short: string;
    unit: string;
    sequence: number;
    status: StationStatus;
    result: string | null;
    flag: ResultFlag | null;
    recordedBy: string | null;
    /** Petugas/dokter yang sedang memeriksa (diisi saat stasiun dimulai). */
    performedBy?: string | null;
    startedAt: string | null;
    finishedAt: string | null;
};

export type Visit = {
    id: string;
    source: 'PORTAL' | 'FRONT_OFFICE' | 'BATCH';
    queueNumber: string | null;
    purpose: VisitPurpose;
    purposeLabel: string;
    status: VisitStatus;
    statusLabel: string;
    visitDate: string;
    registeredAt: string | null;
    /** Waktu pasien menekan "Saya sudah tiba" (QR kedatangan) atau ditandai hadir oleh FO. */
    arrivedAt?: string | null;
    /** Tanda vital & persetujuan menunggu dipanggil (didaftarkan tanpa tanda vital). */
    intakePending?: boolean;
    vitalsCalledAt?: string | null;
    patient: {
        id: number | null;
        name: string | null;
        medicalRecordNumber: string | null;
        nik: string | null;
        gender: 'L' | 'P' | null;
        birthDate: string | null;
        age: number | null;
        phone: string | null;
        companyId: number | null;
        companyName: string | null;
        jobPosition: string | null;
        workArea: WorkArea | null;
    };
    mcuType: string | null;
    mcuTypeLabel: string | null;
    packageId: number | null;
    packageName: string | null;
    packagePrice: number | null;
    includesTreadmill: boolean;
    treadmillPrice: number | null;
    includesVisus: boolean;
    visusPrice: number | null;
    /** Tarif konsultasi Pelayanan Umum (dibayar pasien). */
    consultationFee: number | null;
    totalPrice: number | null;
    hasMeasurements?: boolean;
    destinationPoli: string | null;
    complaint: string | null;
    consentSigned?: boolean;
    progress?: number;
    stations?: VisitStation[];
    consultation?: {
        diagnosis: string;
        examinedBy: string | null;
        examinedAt: string | null;
    } | null;
    fitToWork?: {
        decision: FitStatus;
        decisionLabel: string;
        certificateNumber: string;
        followUpPoli: string | null;
        followUpDate: string | null;
    } | null;
};

export type StationInfo = {
    code: string;
    label: string;
    short: string;
    unit: string;
};

export type PackageOption = {
    id: number;
    code: string;
    name: string;
    price: number;
    normalPrice: number;
    /** Harga tambahan Treadmill; null = tidak tersedia untuk paket ini. */
    addons: { treadmill: number | null };
    /** Paket berisi pemeriksaan Visus (dicentang di checklist paket). */
    includesVisus: boolean;
};

/** Pengaturan lokal per paket MCU: Treadmill (tambahan berbayar) & Visus (bagian checklist paket). */
export type PackageAddons = {
    treadmillEnabled: boolean;
    treadmillPrice: number | null;
    visusEnabled: boolean;
    /** Paket umum/perorangan: ditawarkan ke pasien yang perusahaannya tidak punya kontrak. */
    isGeneral: boolean;
    /** Paket khusus milik satu perusahaan (tidak ditawarkan ke perusahaan lain / pasien perorangan). */
    ownerCompanyId: number | null;
    ownerCompanyName: string | null;
    /** Perusahaan pemilik paket sudah dihapus. */
    ownerArchived?: boolean;
};

export type Option = {
    value: string;
    label: string;
};

/** Antropometri & tanda vital yang diukur Front Office saat registrasi. */
export type Measurements = {
    height_cm: string | number;
    weight_kg: string | number;
    waist_cm: string | number;
    systolic: string | number;
    diastolic: string | number;
    pulse: string | number;
    respiration: string | number;
    temperature: string | number;
};
