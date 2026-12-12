import { Link, useForm } from '@inertiajs/react';
import { BriefcaseBusiness, KeyRound, MapPin, UserRound } from 'lucide-react';
import type { FormEvent } from 'react';

import CompanySelect, { OTHER_COMPANY_OPTION } from '@/components/form/company-select';
import FormField from '@/components/form/form-field';
import FormSection from '@/components/form/form-section';
import { inputClass } from '@/components/form/input-styles';
import RegionSelect from '@/components/form/region-select';
import { useRegions } from '@/hooks/use-regions';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { getTodayDate } from '@/lib/utils';
import type { Company, Patient } from '@/types/api';

type PatientFormProps = {
    /** Dibuka dari Pendaftaran FO: setelah disimpan kembali ke sana. */
    returnTo?: 'pendaftaran' | null;
    patient: Patient | null;
    companies: Company[];
};

/**
 * Tambah pasien dari loket (POST /cms/patients) atau ubah data pasien (PATCH /cms/patients/{id}).
 * Backend hanya mengizinkan perubahan NIK, nama, telepon, alamat, perusahaan, dan posisi.
 */
export default function PatientForm({ patient, companies, returnTo }: PatientFormProps) {
    const isEdit = patient !== null;
    const employment = patient?.currentEmployment;

    const form = useForm({
        fullName: patient?.fullName ?? '',
        nik: patient?.nik ?? '',
        birthPlace: '',
        birthDate: '',
        gender: '',
        nationality: 'Indonesia',
        address: patient?.address ?? '',
        provinceId: '',
        regencyId: '',
        districtId: '',
        villageId: '',
        phone: patient?.phone ?? '',
        companySelection: employment?.companyId ? String(employment.companyId) : employment?.companyName ? OTHER_COMPANY_OPTION : '',
        companyNameOther: employment?.companyId ? '' : (employment?.companyName ?? ''),
        position: employment?.position ?? '',
        createAccount: false,
        email: '',
        password: '',
    });

    const regions = useRegions({
        provinceId: form.data.provinceId,
        regencyId: form.data.regencyId,
        districtId: form.data.districtId,
    });

    const regionName = (list: { id: string; name: string }[], id: string) => list.find((item) => item.id === id)?.name ?? '';

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (isEdit) {
            form.transform((data) => ({
                nik: data.nik,
                fullName: data.fullName,
                phone: data.phone,
                address: data.address,
                companySelection: data.companySelection,
                companyNameOther: data.companyNameOther,
                position: data.position,
                returnTo,
            }));
            form.patch(`/cms/patients/${patient.id}`);
            return;
        }

        form.transform((data) => ({
            ...data,
            returnTo,
            provinceName: regionName(regions.provinces.items, data.provinceId),
            regencyName: regionName(regions.regencies.items, data.regencyId),
            districtName: regionName(regions.districts.items, data.districtId),
            villageName: regionName(regions.villages.items, data.villageId),
        }));
        form.post('/cms/patients');
    }

    const text = (name: 'fullName' | 'nik' | 'birthPlace' | 'birthDate' | 'nationality' | 'phone' | 'position' | 'email' | 'password', label: string, type = 'text') => (
        <FormField id={name} label={label} error={form.errors[name]}>
            <input
                id={name}
                type={type}
                value={form.data[name]}
                max={type === 'date' ? getTodayDate() : undefined}
                onChange={(event) => form.setData(name, event.target.value)}
                className={inputClass(form.errors[name])}
            />
        </FormField>
    );

    return (
        <CmsLayout title={isEdit ? `Ubah ${patient.fullName}` : 'Tambah Pasien'} description={isEdit ? `No. RM ${patient.medicalRecordNumber ?? '-'}` : 'Pendaftaran pasien dari loket registrasi'}>
            <form onSubmit={handleSubmit} className="max-w-3xl space-y-6">
                <FormSection icon={UserRound} title="Identitas Pasien" description="Data diri sesuai identitas resmi">
                    {text('fullName', 'Nama Lengkap')}
                    {text('nik', 'NIK (16 digit)')}

                    {!isEdit && (
                        <>
                            <div className="grid gap-5 sm:grid-cols-2">
                                {text('birthPlace', 'Tempat Lahir')}
                                {text('birthDate', 'Tanggal Lahir', 'date')}
                            </div>

                            <FormField id="gender" label="Jenis Kelamin" error={form.errors.gender}>
                                <div className="flex gap-6">
                                    {[
                                        { value: 'L', label: 'Laki-laki' },
                                        { value: 'P', label: 'Perempuan' },
                                    ].map((option) => (
                                        <label key={option.value} className="flex items-center gap-2 text-sm text-slate-600">
                                            <input
                                                type="radio"
                                                name="gender"
                                                checked={form.data.gender === option.value}
                                                onChange={() => form.setData('gender', option.value)}
                                                className="accent-primary"
                                            />
                                            {option.label}
                                        </label>
                                    ))}
                                </div>
                            </FormField>

                            {text('nationality', 'Kewarganegaraan')}
                        </>
                    )}

                    {text('phone', 'Nomor Telepon / WhatsApp')}

                    <FormField id="address" label="Alamat Lengkap" error={form.errors.address}>
                        <textarea
                            id="address"
                            rows={3}
                            value={form.data.address}
                            onChange={(event) => form.setData('address', event.target.value)}
                            className={inputClass(form.errors.address)}
                        />
                    </FormField>
                </FormSection>

                {!isEdit && (
                    <FormSection icon={MapPin} title="Wilayah Domisili" description="Pilih wilayah sesuai alamat tempat tinggal">
                        <RegionSelect
                            name="provinceId"
                            label="Provinsi"
                            placeholder="Pilih provinsi"
                            loadingText="Memuat provinsi..."
                            options={regions.provinces.items}
                            isLoading={regions.provinces.isLoading}
                            disabled={false}
                            value={form.data.provinceId}
                            error={form.errors.provinceId}
                            onChange={(value) => form.setData({ ...form.data, provinceId: value, regencyId: '', districtId: '', villageId: '' })}
                            onBlur={() => {}}
                        />
                        <RegionSelect
                            name="regencyId"
                            label="Kabupaten/Kota"
                            placeholder="Pilih kabupaten/kota"
                            loadingText="Memuat kabupaten/kota..."
                            options={regions.regencies.items}
                            isLoading={regions.regencies.isLoading}
                            disabled={!form.data.provinceId}
                            value={form.data.regencyId}
                            error={form.errors.regencyId}
                            onChange={(value) => form.setData({ ...form.data, regencyId: value, districtId: '', villageId: '' })}
                            onBlur={() => {}}
                        />
                        <RegionSelect
                            name="districtId"
                            label="Kecamatan"
                            placeholder="Pilih kecamatan"
                            loadingText="Memuat kecamatan..."
                            options={regions.districts.items}
                            isLoading={regions.districts.isLoading}
                            disabled={!form.data.regencyId}
                            value={form.data.districtId}
                            error={form.errors.districtId}
                            onChange={(value) => form.setData({ ...form.data, districtId: value, villageId: '' })}
                            onBlur={() => {}}
                        />
                        <RegionSelect
                            name="villageId"
                            label="Kelurahan/Desa"
                            placeholder="Pilih kelurahan/desa"
                            loadingText="Memuat kelurahan/desa..."
                            options={regions.villages.items}
                            isLoading={regions.villages.isLoading}
                            disabled={!form.data.districtId}
                            value={form.data.villageId}
                            error={form.errors.villageId}
                            onChange={(value) => form.setData('villageId', value)}
                            onBlur={() => {}}
                        />
                        {regions.error && <p className="text-sm text-red-600">{regions.error}</p>}
                    </FormSection>
                )}

                <FormSection icon={BriefcaseBusiness} title="Informasi Perusahaan" description="Opsional untuk pasien umum">
                    <CompanySelect
                        companies={companies}
                        value={form.data.companySelection}
                        otherName={form.data.companyNameOther}
                        onChange={(value) => form.setData('companySelection', value)}
                        onOtherNameChange={(value) => form.setData('companyNameOther', value)}
                        error={form.errors.companySelection}
                        otherError={form.errors.companyNameOther}
                        allowEmpty
                    />
                    {text('position', 'Posisi / Jabatan (opsional)')}
                </FormSection>

                {!isEdit && (
                    <FormSection icon={KeyRound} title="Akun Portal Pasien" description="Opsional: buatkan akun agar pasien bisa login">
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                checked={form.data.createAccount}
                                onChange={(event) => form.setData('createAccount', event.target.checked)}
                                className="h-4 w-4 accent-primary"
                            />
                            Buat akun portal untuk pasien ini
                        </label>

                        {form.data.createAccount && (
                            <div className="grid gap-5 sm:grid-cols-2">
                                {text('email', 'Email', 'email')}
                                {text('password', 'Password Awal', 'password')}
                            </div>
                        )}
                    </FormSection>
                )}

                <div className="flex gap-3">
                    <button type="submit" disabled={form.processing} className={buttonClass.primary}>
                        {form.processing ? 'Menyimpan...' : 'Simpan'}
                    </button>
                    <Link href={isEdit ? `/cms/patients/${patient.id}` : '/cms/patients'} className={buttonClass.secondary}>
                        Batal
                    </Link>
                </div>
            </form>
        </CmsLayout>
    );
}
