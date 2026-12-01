/**
 * Bentuk data dari backend MEIDAC (lihat OpenAPI `/api/v1/docs/openapi.yaml`).
 * Field yang tidak dijamin ada ditandai opsional.
 */

export type PaginationMeta = {
    page: number;
    limit: number;
    total: number;
    totalPages: number;
};

export type Paginated<T> = {
    items: T[];
    meta: PaginationMeta;
};

export type ActiveStatus = 'ACTIVE' | 'INACTIVE';
export type PackageStatus = 'DRAFT' | 'ACTIVE' | 'INACTIVE';
export type CompanyStatus = 'ACTIVE' | 'INACTIVE' | 'EXPIRED';
export type CooperationType = 'MOU' | 'NON_MOU';
export type CmsRole = 'SUPER_ADMIN' | 'REGISTRATION' | 'DOCTOR' | 'FINANCE' | 'MANAGEMENT';

export type CmsUser = {
    id?: number;
    name?: string;
    email?: string;
    role?: CmsRole;
    status?: ActiveStatus;
    lastLoginAt?: string | null;
};

export type PatientSessionUser = {
    id?: number;
    fullName?: string;
    email?: string;
    medicalRecordNumber?: string;
};

export type ExaminationCategory = {
    id: number;
    code?: string;
    name: string;
    unit?: { id: number; code?: string; name: string } | null;
};

export type Examination = {
    id: number;
    legacyId?: number | null;
    code: string;
    name: string;
    unit?: string | null;
    referenceRange?: string | null;
    basePrice?: number;
    description?: string | null;
    sortOrder?: number;
    status: ActiveStatus;
    category?: ExaminationCategory | null;
    categoryId?: number;
};

/** Opsi kategori untuk dropdown form item pemeriksaan. */
export type CategoryOption = {
    id: number | string;
    name: string;
    unitName: string;
};

/** Pohon checklist: Penunjang Medis → Sub-kategori → Item. */
export type ExaminationTreeUnit = {
    id: number | string;
    code: string | null;
    name: string;
    categories: {
        id: number | string;
        code: string | null;
        name: string;
        items: {
            id: number;
            code: string | null;
            name: string;
            unit: string | null;
            status: ActiveStatus;
            checked: boolean;
        }[];
    }[];
};

export type McuPackage = {
    id: number;
    code: string;
    name: string;
    description?: string | null;
    price: number;
    version?: number;
    effectiveFrom?: string | null;
    status: PackageStatus;
    examinationsCount?: number | null;
    examinations?: Examination[];
    updatedAt?: string;
};

export type PriceHistory = Record<string, unknown>;

export type Company = {
    id: number;
    code: string;
    name: string;
    address?: string;
    phone?: string;
    contactEmail?: string;
    picName?: string | null;
    picPhone?: string | null;
    cooperationType: CooperationType;
    contractNumber?: string | null;
    cooperationStartDate?: string | null;
    cooperationEndDate?: string | null;
    cooperationNotes?: string | null;
    status?: CompanyStatus;
    employeesCount?: number | null;
    mcuPackagesCount?: number | null;
};

/** Paket MCU yang terpasang pada perusahaan (bentuk respons belum dicontohkan di OpenAPI). */
export type CompanyPackage = {
    id?: number;
    mcuPackageId?: number;
    customPrice?: number | null;
    packageCodeAlias?: string | null;
    status?: ActiveStatus;
    effectiveFrom?: string | null;
    effectiveUntil?: string | null;
    mcuPackage?: Partial<McuPackage>;
    package?: Partial<McuPackage>;
    code?: string;
    name?: string;
    price?: number;
};

export type PatientRegion = {
    provinceId?: string;
    provinceName?: string;
    regencyId?: string;
    regencyName?: string;
    districtId?: string;
    districtName?: string;
    villageId?: string;
    villageName?: string;
};

export type Patient = {
    id: number;
    medicalRecordNumber?: string;
    nik: string;
    fullName: string;
    birthPlace?: string;
    birthDate?: string;
    gender?: 'L' | 'P';
    nationality?: string;
    phone?: string;
    address?: string;
    region?: PatientRegion;
    account?: {
        id?: number;
        email?: string;
        status?: string;
        emailVerified?: boolean;
        emailVerifiedAt?: string | null;
    } | null;
    currentEmployment?: {
        companyId?: number | null;
        companyCode?: string | null;
        companyName?: string;
        isMou?: boolean;
        position?: string;
    } | null;
    employmentHistories?: Record<string, unknown>[];
};
