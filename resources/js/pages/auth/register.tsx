import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    BriefcaseBusiness,
    Building2,
    Globe,
    LoaderCircle,
    LockKeyhole,
    Mail,
    MapPin,
    Phone,
    UserRound,
} from 'lucide-react';
import { useState, type FocusEvent, type FormEvent } from 'react';

import BackLink from '@/components/back-link';
import FormField from '@/components/form/form-field';
import FormSection from '@/components/form/form-section';
import IconInput from '@/components/form/icon-input';
import { inputClass } from '@/components/form/input-styles';
import PasswordInput from '@/components/form/password-input';
import RegionSelect from '@/components/form/region-select';
import { useRegions } from '@/hooks/use-regions';
import PatientLayout from '@/layouts/patient-layout';
import {
    isRegisterField,
    OTHER_COMPANY,
    REGISTER_FIELDS,
    validateRegisterField,
    validateRegisterForm,
    type RegisterErrors,
    type RegisterField,
} from '@/lib/register-validation';
import { getTodayDate } from '@/lib/utils';

type FieldEvent = FocusEvent<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>;

type CompanyOption = { id: number; code: string; name: string };

type RegisterProps = {
    /** Perusahaan MOU aktif dari GET /api/v1/public/companies (dimuat setelah halaman tampil). */
    companies?: CompanyOption[];
    /** Dibuka petugas FO yang login CMS. */
    staffMode?: boolean;
};

export default function Register({ companies, staffMode = false }: RegisterProps) {
    const { flash } = usePage();
    const registration = flash.registration;

    // Wilayah domisili (berjenjang)
    const [provinceId, setProvinceId] = useState('');
    const [regencyId, setRegencyId] = useState('');
    const [districtId, setDistrictId] = useState('');
    const [villageId, setVillageId] = useState('');
    const regions = useRegions({ provinceId, regencyId, districtId });

    // Perusahaan
    const [company, setCompany] = useState('');

    // Status formulir
    const [errors, setErrors] = useState<RegisterErrors>({});
    const [formError, setFormError] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);

    function clearErrors(...fields: RegisterField[]) {
        setErrors((previous) => {
            const next = { ...previous };
            fields.forEach((field) => delete next[field]);
            return next;
        });
    }

    /** Validasi satu field saat pasien meninggalkan input. */
    function handleBlur(event: FieldEvent) {
        const { form, name } = event.currentTarget;
        if (!form || !isRegisterField(name)) return;

        const nextErrors: RegisterErrors = { [name]: validateRegisterField(name, form) };

        // Cek ulang konfirmasi password bila password diubah.
        const confirmPassword = form.elements.namedItem('confirmPassword') as HTMLInputElement | null;
        if (name === 'password' && confirmPassword?.value) {
            nextErrors.confirmPassword = validateRegisterField('confirmPassword', form);
        }

        setErrors((previous) => ({ ...previous, ...nextErrors }));
    }

    function handleProvinceChange(value: string) {
        setProvinceId(value);
        setRegencyId('');
        setDistrictId('');
        setVillageId('');
        clearErrors('provinceId', 'regencyId', 'districtId', 'villageId');
    }

    function handleRegencyChange(value: string) {
        setRegencyId(value);
        setDistrictId('');
        setVillageId('');
        clearErrors('regencyId', 'districtId', 'villageId');
    }

    function handleDistrictChange(value: string) {
        setDistrictId(value);
        setVillageId('');
        clearErrors('districtId', 'villageId');
    }

    function handleVillageChange(value: string) {
        setVillageId(value);
        clearErrors('villageId');
    }

    function handleCompanyChange(value: string) {
        setCompany(value);
        clearErrors('companySelection', 'companyNameOther');
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const form = event.currentTarget;
        const nextErrors = validateRegisterForm(form);

        setErrors(nextErrors);
        setFormError('');

        const firstInvalidField = REGISTER_FIELDS.find((field) => nextErrors[field]);

        if (firstInvalidField) {
            focusField(form, firstInvalidField);
            return;
        }

        // POST /register → backend POST /api/v1/patients/register
        router.post('/register', buildPayload(form), {
            preserveScroll: true,
            onStart: () => setIsSubmitting(true),
            onFinish: () => setIsSubmitting(false),
            onError: (serverErrors) => {
                const { form: generalError, ...fieldErrors } = serverErrors;
                setErrors(fieldErrors as RegisterErrors);
                setFormError(generalError ?? '');

                const firstServerError = REGISTER_FIELDS.find((field) => fieldErrors[field]);
                if (firstServerError) focusField(form, firstServerError);
            },
            onSuccess: () => {
                form.reset();
                handleProvinceChange('');
                setCompany('');
                window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
            },
        });
    }

    /** Data form + nama wilayah (backend menyimpan ID dan nama wilayah). */
    function buildPayload(form: HTMLFormElement) {
        const data = Object.fromEntries(new FormData(form)) as Record<string, string>;
        const regionName = (list: { id: string; name: string }[], id: string) =>
            list.find((item) => item.id === id)?.name ?? '';

        return {
            ...data,
            provinceName: regionName(regions.provinces.items, provinceId),
            regencyName: regionName(regions.regencies.items, regencyId),
            districtName: regionName(regions.districts.items, districtId),
            villageName: regionName(regions.villages.items, villageId),
        };
    }

    function focusField(form: HTMLFormElement, field: RegisterField) {
        form.querySelector<HTMLElement>(`[name="${field}"]`)?.focus();
    }

    return (
        <PatientLayout className="bg-surface px-4 py-8 sm:px-6 sm:py-12">
            <Head title="Registrasi Pasien" />

            <div className="mx-auto max-w-3xl">
                <RegisterBanner />

                <BackLink href="/" className="mb-6">
                    Kembali ke Beranda
                </BackLink>

                <form
                    onSubmit={handleSubmit}
                    noValidate
                    className="space-y-6"
                >
                    {/* 01 — Identitas pasien */}
                    <FormSection icon={UserRound} title="Identitas Pasien" description="Data diri sesuai identitas resmi">
                        <FormField id="fullName" label="Nama Lengkap Sesuai KTP" error={errors.fullName}>
                            <input
                                id="fullName"
                                name="fullName"
                                required
                                autoComplete="name"
                                placeholder="Masukkan nama lengkap"
                                onBlur={handleBlur}
                                aria-invalid={!!errors.fullName}
                                className={inputClass(errors.fullName)}
                            />
                        </FormField>

                        <FormField id="nik" label="Nomor Induk Kependudukan (NIK)" error={errors.nik}>
                            <input
                                id="nik"
                                name="nik"
                                required
                                inputMode="numeric"
                                maxLength={16}
                                placeholder="Masukkan 16 digit NIK"
                                onInput={(event) => {
                                    // Hanya angka, maksimal 16 digit.
                                    const input = event.currentTarget;
                                    input.value = input.value.replace(/\D/g, '').slice(0, 16);
                                }}
                                onBlur={handleBlur}
                                aria-invalid={!!errors.nik}
                                className={inputClass(errors.nik)}
                            />
                        </FormField>

                        <div className="grid gap-5 sm:grid-cols-2">
                            <FormField id="birthPlace" label="Tempat Lahir" error={errors.birthPlace}>
                                <input
                                    id="birthPlace"
                                    name="birthPlace"
                                    required
                                    placeholder="Kota kelahiran"
                                    onBlur={handleBlur}
                                    aria-invalid={!!errors.birthPlace}
                                    className={inputClass(errors.birthPlace)}
                                />
                            </FormField>

                            <FormField id="birthDate" label="Tanggal Lahir" error={errors.birthDate}>
                                <input
                                    id="birthDate"
                                    name="birthDate"
                                    type="date"
                                    required
                                    max={getTodayDate()}
                                    onBlur={handleBlur}
                                    aria-invalid={!!errors.birthDate}
                                    className={inputClass(errors.birthDate)}
                                />
                            </FormField>
                        </div>

                        <FormField id="gender" label="Jenis Kelamin" error={errors.gender}>
                            <div id="gender" className="flex flex-wrap gap-6" aria-invalid={!!errors.gender}>
                                {[
                                    { value: 'L', label: 'Laki-laki' },
                                    { value: 'P', label: 'Perempuan' },
                                ].map((option) => (
                                    <label key={option.value} className="flex items-center gap-2 text-sm text-slate-600">
                                        <input
                                            type="radio"
                                            name="gender"
                                            value={option.value}
                                            required
                                            onChange={() => clearErrors('gender')}
                                            className="accent-primary"
                                        />
                                        {option.label}
                                    </label>
                                ))}
                            </div>
                        </FormField>

                        <FormField id="nationality" label="Kewarganegaraan" error={errors.nationality}>
                            <IconInput icon={Globe}>
                                <input
                                    id="nationality"
                                    name="nationality"
                                    required
                                    defaultValue="Indonesia"
                                    placeholder="Contoh: Indonesia"
                                    onBlur={handleBlur}
                                    aria-invalid={!!errors.nationality}
                                    className={inputClass(errors.nationality, 'pl-11')}
                                />
                            </IconInput>
                        </FormField>

                        <FormField id="address" label="Alamat Lengkap" error={errors.address}>
                            <textarea
                                id="address"
                                name="address"
                                required
                                rows={3}
                                placeholder="Nama jalan, nomor rumah, RT/RW, dan detail alamat"
                                onBlur={handleBlur}
                                aria-invalid={!!errors.address}
                                className={inputClass(errors.address)}
                            />
                        </FormField>
                    </FormSection>

                    {/* 02 — Wilayah domisili */}
                    <FormSection
                        icon={MapPin}
                        title="Wilayah Domisili"
                        description="Pilih wilayah sesuai alamat tempat tinggal"
                    >
                        <RegionSelect
                            name="provinceId"
                            label="Provinsi"
                            placeholder="Pilih provinsi"
                            loadingText="Memuat provinsi..."
                            options={regions.provinces.items}
                            isLoading={regions.provinces.isLoading}
                            disabled={false}
                            value={provinceId}
                            error={errors.provinceId}
                            onChange={handleProvinceChange}
                            onBlur={handleBlur}
                        />

                        <RegionSelect
                            name="regencyId"
                            label="Kabupaten/Kota"
                            placeholder="Pilih kabupaten/kota"
                            loadingText="Memuat kabupaten/kota..."
                            options={regions.regencies.items}
                            isLoading={regions.regencies.isLoading}
                            disabled={!provinceId}
                            value={regencyId}
                            error={errors.regencyId}
                            onChange={handleRegencyChange}
                            onBlur={handleBlur}
                        />

                        <RegionSelect
                            name="districtId"
                            label="Kecamatan"
                            placeholder="Pilih kecamatan"
                            loadingText="Memuat kecamatan..."
                            options={regions.districts.items}
                            isLoading={regions.districts.isLoading}
                            disabled={!regencyId}
                            value={districtId}
                            error={errors.districtId}
                            onChange={handleDistrictChange}
                            onBlur={handleBlur}
                        />

                        <RegionSelect
                            name="villageId"
                            label="Kelurahan/Desa"
                            placeholder="Pilih kelurahan/desa"
                            loadingText="Memuat kelurahan/desa..."
                            options={regions.villages.items}
                            isLoading={regions.villages.isLoading}
                            disabled={!districtId}
                            value={villageId}
                            error={errors.villageId}
                            onChange={handleVillageChange}
                            onBlur={handleBlur}
                        />

                        {regions.error && (
                            <div className="rounded-xl bg-red-50 p-3 text-sm text-red-700">{regions.error}</div>
                        )}

                        {regions.isLoading && (
                            <p className="flex items-center gap-2 text-xs text-slate-400">
                                <LoaderCircle size={14} className="animate-spin" />
                                Sedang memuat data wilayah...
                            </p>
                        )}
                    </FormSection>

                    {/* 03 — Informasi kontak */}
                    <FormSection
                        icon={Phone}
                        title="Informasi Kontak"
                        description="Informasi untuk komunikasi dan administrasi"
                    >
                        <FormField id="phone" label="Nomor Telepon / WhatsApp" error={errors.phone}>
                            <IconInput icon={Phone}>
                                <input
                                    id="phone"
                                    name="phone"
                                    type="tel"
                                    required
                                    autoComplete="tel"
                                    inputMode="tel"
                                    placeholder="Contoh: 081234567890"
                                    onBlur={handleBlur}
                                    aria-invalid={!!errors.phone}
                                    className={inputClass(errors.phone, 'pl-11')}
                                />
                            </IconInput>
                        </FormField>

                        <FormField id="email" label="Email" error={errors.email}>
                            <IconInput icon={Mail}>
                                <input
                                    id="email"
                                    name="email"
                                    type="email"
                                    required
                                    autoComplete="email"
                                    placeholder="nama@email.com"
                                    onBlur={handleBlur}
                                    aria-invalid={!!errors.email}
                                    className={inputClass(errors.email, 'pl-11')}
                                />
                            </IconInput>
                        </FormField>
                    </FormSection>

                    {/* 04 — Informasi perusahaan */}
                    <FormSection
                        icon={BriefcaseBusiness}
                        title="Informasi Perusahaan"
                        description="Informasi perusahaan tempat Anda bekerja"
                    >
                        <FormField
                            id="companySelection"
                            label="Perusahaan"
                            error={errors.companySelection || errors.companyNameOther}
                        >
                            <IconInput icon={Building2}>
                                <select
                                    id="companySelection"
                                    name="companySelection"
                                    required
                                    value={company}
                                    onChange={(event) => handleCompanyChange(event.target.value)}
                                    onBlur={handleBlur}
                                    aria-invalid={!!errors.companySelection}
                                    className={inputClass(errors.companySelection || errors.companyNameOther, 'pl-11')}
                                >
                                    <option value="">
                                        {companies === undefined ? 'Memuat perusahaan...' : 'Pilih perusahaan'}
                                    </option>
                                    {companies?.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                    <option value={OTHER_COMPANY}>Lainnya (Non-MOU)</option>
                                </select>
                            </IconInput>

                            {company === OTHER_COMPANY && (
                                <div className="mt-3 space-y-2">
                                    <input
                                        id="companyNameOther"
                                        name="companyNameOther"
                                        required
                                        placeholder="Tuliskan nama perusahaan"
                                        onBlur={handleBlur}
                                        aria-invalid={!!errors.companyNameOther}
                                        className={inputClass(errors.companyNameOther)}
                                    />
                                    <p className="text-xs leading-5 text-slate-500">
                                        Pilih ini jika perusahaan Anda belum memiliki kerja sama (MOU) dengan Klinik
                                        Klinika Medika Utama.
                                    </p>
                                </div>
                            )}
                        </FormField>

                        <FormField id="position" label="Posisi / Jabatan" error={errors.position}>
                            <input
                                id="position"
                                name="position"
                                required
                                placeholder="Contoh: Operator, Supervisor, Staff"
                                onBlur={handleBlur}
                                aria-invalid={!!errors.position}
                                className={inputClass(errors.position)}
                            />
                        </FormField>
                    </FormSection>

                    {/* 05 — Informasi akun */}
                    <FormSection icon={LockKeyhole} title="Informasi Akun" description="Buat password untuk akun MEIDAC">
                        <FormField id="password" label="Password" error={errors.password}>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                minLength={8}
                                autoComplete="new-password"
                                placeholder="Minimal 8 karakter"
                                onBlur={handleBlur}
                                error={errors.password}
                            />
                        </FormField>

                        <FormField id="confirmPassword" label="Konfirmasi Password" error={errors.confirmPassword}>
                            <PasswordInput
                                id="confirmPassword"
                                name="confirmPassword"
                                required
                                minLength={8}
                                autoComplete="new-password"
                                placeholder="Masukkan ulang password"
                                onBlur={handleBlur}
                                error={errors.confirmPassword}
                            />
                        </FormField>

                        <p className="text-xs leading-5 text-slate-500">
                            Gunakan password minimal 8 karakter. Jangan membagikan password kepada orang lain.
                        </p>
                    </FormSection>

                    {staffMode && !registration && (
                        <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900">
                            <b>Mode petugas Front Office.</b> Untuk pengembangan pakai email uji; pasien tanpa HP tidak perlu verifikasi email. Setelah berhasil, lanjut ke Pendaftaran FO.
                        </div>
                    )}

                    {formError && (
                        <div
                            role="alert"
                            className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm leading-6 text-red-700"
                        >
                            {formError}
                        </div>
                    )}

                    {registration?.frontOfficeUrl && (
                        <div role="status" className="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm leading-6 text-emerald-900">
                            <p className="font-semibold">{registration.name ?? 'Pasien'} berhasil didaftarkan.</p>
                            <p>Lanjutkan di Pendaftaran FO: pilih tujuan & paket, tanda tangan persetujuan, lalu cetak struk antrean.</p>
                            <div className="mt-3 flex flex-col gap-2 sm:flex-row">
                                <a href={registration.frontOfficeUrl} className="inline-flex items-center justify-center rounded-xl bg-primary px-4 py-2.5 font-semibold text-white">
                                    Lanjut ke Pendaftaran FO
                                </a>
                                <a href="/register" className="inline-flex items-center justify-center rounded-xl border border-emerald-300 bg-white px-4 py-2.5 font-semibold text-emerald-800">
                                    Daftarkan pasien lain
                                </a>
                            </div>
                        </div>
                    )}

                    {registration && !registration.frontOfficeUrl && (
                        <div
                            role="status"
                            className="rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm leading-6 text-blue-800"
                        >
                            <p>{registration.message}</p>
                            <p className="mt-1">Selanjutnya masuk ke portal dengan NIK atau No. HP dan password Anda.</p>

                            {registration.verificationUrl && (
                                <a
                                    href={registration.verificationUrl}
                                    className="mt-3 inline-block font-semibold text-primary underline"
                                >
                                    Verifikasi Email (Pengujian)
                                </a>
                            )}
                        </div>
                    )}

                    <div className="space-y-5">
                        <button
                            type="submit"
                            disabled={isSubmitting}
                            className="flex w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 py-4 text-sm font-semibold text-white shadow-md shadow-navy/10 transition hover:bg-[#21669F] disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            {isSubmitting && <LoaderCircle size={18} className="animate-spin" />}
                            {isSubmitting ? 'Sedang Memproses...' : 'Daftar Sekarang'}
                        </button>

                        <p className="text-center text-sm text-slate-500">
                            Sudah memiliki akun?{' '}
                            <Link href="/login" className="font-semibold text-primary hover:underline">
                                Masuk
                            </Link>
                        </p>
                    </div>
                </form>

                <p className="mt-8 text-center text-xs leading-6 text-slate-400">
                    Klinik Klinika Medika Utama · MEIDAC Patient Portal
                </p>
            </div>
        </PatientLayout>
    );
}

/** Banner biru di atas formulir registrasi. */
function RegisterBanner() {
    return (
        <div className="mb-8 overflow-hidden rounded-2xl bg-gradient-to-r from-navy to-[#1C5488] px-6 py-8 text-white shadow-sm sm:px-9 sm:py-9">
            <p className="text-xs font-bold tracking-[0.2em] text-[#83D8D4]">MEIDAC PATIENT PORTAL</p>
            <h1 className="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">Registrasi Pasien</h1>
            <p className="mt-3 max-w-2xl text-sm leading-7 text-blue-100">
                Lengkapi data diri Anda untuk membuat akun MEIDAC Patient Portal Klinik Klinika Medika Utama. Pastikan
                informasi yang dimasukkan sesuai dengan identitas Anda.
            </p>
            <div className="mt-6 h-1 w-16 rounded-full bg-[#35C2B5]" />
        </div>
    );
}
