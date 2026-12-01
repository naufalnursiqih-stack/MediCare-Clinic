import { getTodayDate } from '@/lib/utils';

/** Nama field formulir registrasi yang divalidasi, berurutan sesuai tampilan. */
export const REGISTER_FIELDS = [
    'fullName',
    'nik',
    'birthPlace',
    'birthDate',
    'gender',
    'nationality',
    'address',
    'provinceId',
    'regencyId',
    'districtId',
    'villageId',
    'phone',
    'email',
    'companySelection',
    'companyNameOther',
    'position',
    'password',
    'confirmPassword',
] as const;

export type RegisterField = (typeof REGISTER_FIELDS)[number];

export type RegisterErrors = Partial<Record<RegisterField, string>>;

/** Nilai pilihan perusahaan untuk perusahaan non-MOU. */
export const OTHER_COMPANY = 'Lainnya';

const PHONE_PATTERN = /^(?:08|628|\+628)[1-9]\d{6,10}$/;
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/**
 * Aturan validasi per field. Setiap aturan menerima nilai field (sudah di-trim)
 * dan seluruh data form, lalu mengembalikan pesan error atau string kosong.
 */
const rules: Record<RegisterField, (value: string, data: FormData) => string> = {
    fullName: (value) => {
        if (!value) return 'Nama lengkap wajib diisi.';
        if (value.length < 3) return 'Nama minimal 3 karakter.';
        return '';
    },

    nik: (value) => {
        if (!value) return 'NIK wajib diisi.';
        if (!/^\d{16}$/.test(value)) return 'NIK harus terdiri dari tepat 16 digit angka.';
        return '';
    },

    birthPlace: (value) => (value ? '' : 'Tempat lahir wajib diisi.'),

    birthDate: (value) => {
        if (!value) return 'Tanggal lahir wajib diisi.';
        if (value > getTodayDate()) return 'Tanggal lahir tidak boleh melebihi hari ini.';
        return '';
    },

    gender: (value) => (value ? '' : 'Silakan pilih jenis kelamin.'),

    nationality: (value) => (value ? '' : 'Kewarganegaraan wajib diisi.'),

    address: (value) => {
        if (!value) return 'Alamat lengkap wajib diisi.';
        if (value.length < 5) return 'Alamat terlalu singkat.';
        return '';
    },

    provinceId: (value) => (value ? '' : 'Provinsi wajib dipilih.'),
    regencyId: (value) => (value ? '' : 'Kabupaten/kota wajib dipilih.'),
    districtId: (value) => (value ? '' : 'Kecamatan wajib dipilih.'),
    villageId: (value) => (value ? '' : 'Kelurahan/desa wajib dipilih.'),

    phone: (value) => {
        if (!value) return 'Nomor WhatsApp wajib diisi.';
        const phone = value.replace(/[\s()-]/g, '');
        if (!PHONE_PATTERN.test(phone)) return 'Masukkan nomor WhatsApp Indonesia yang valid.';
        return '';
    },

    email: (value) => {
        if (!value) return 'Email wajib diisi.';
        if (!EMAIL_PATTERN.test(value)) return 'Format email tidak valid.';
        return '';
    },

    companySelection: (value) => (value ? '' : 'Silakan pilih perusahaan.'),

    companyNameOther: (value, data) => {
        if (data.get('companySelection') === OTHER_COMPANY && !value) {
            return 'Nama perusahaan wajib diisi.';
        }
        return '';
    },

    position: (value) => (value ? '' : 'Posisi atau jabatan wajib diisi.'),

    password: (value) => {
        if (!value) return 'Password wajib diisi.';
        if (value.length < 8) return 'Password minimal 8 karakter.';
        return '';
    },

    confirmPassword: (value, data) => {
        if (!value) return 'Konfirmasi password wajib diisi.';
        if (value !== String(data.get('password') ?? '')) return 'Konfirmasi password tidak sama.';
        return '';
    },
};

export function isRegisterField(name: string): name is RegisterField {
    return (REGISTER_FIELDS as readonly string[]).includes(name);
}

/** Memvalidasi satu field berdasarkan isi form saat ini. */
export function validateRegisterField(name: RegisterField, form: HTMLFormElement): string {
    const data = new FormData(form);
    const value = String(data.get(name) ?? '').trim();

    return rules[name](value, data);
}

/** Memvalidasi seluruh field dan hanya mengembalikan field yang error. */
export function validateRegisterForm(form: HTMLFormElement): RegisterErrors {
    const errors: RegisterErrors = {};

    for (const field of REGISTER_FIELDS) {
        const error = validateRegisterField(field, form);

        if (error) {
            errors[field] = error;
        }
    }

    return errors;
}
