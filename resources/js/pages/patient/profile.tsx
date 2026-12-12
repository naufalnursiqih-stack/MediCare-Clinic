import { Head, Link, useForm } from '@inertiajs/react';
import { BriefcaseBusiness, CalendarClock, Camera, LoaderCircle, Phone, UserRound } from 'lucide-react';
import { type FormEvent } from 'react';

import CompanySelect, { OTHER_COMPANY_OPTION } from '@/components/form/company-select';
import FormField from '@/components/form/form-field';
import FormSection from '@/components/form/form-section';
import { inputClass } from '@/components/form/input-styles';
import PatientLayout from '@/layouts/patient-layout';
import { formatLongDate, withVisitId } from '@/lib/utils';
import type { Patient } from '@/types/api';
import type { VisitStatus } from '@/types/clinic';

const statusLabels: Record<VisitStatus, string> = {
    WAITING_CONSENT: 'Menunggu persetujuan',
    CONSENT_QUESTION: 'Perlu penjelasan consent',
    WAITING_REGISTRATION: 'Menunggu verifikasi',
    WAITING: 'Menunggu',
    IN_PROGRESS: 'Diperiksa',
    DONE: 'Selesai',
    CANCELLED: 'Dibatalkan',
    EXPIRED: 'Kedaluwarsa',
};

type Visit = {
    id: string;
    purpose: 'MCU' | 'GENERAL';
    status: VisitStatus;
    visit_date: string;
    queue_number: string | null;
};

type ProfileProps = {
    profile: Patient;
    visits: Visit[];
    photo: string | null;
    companies?: { id: number; name: string }[];
};

/** Profil pasien (GET/PATCH /api/v1/patients/me) + riwayat kunjungan. */
export default function Profile({ profile, visits, photo, companies }: ProfileProps) {
    const employment = profile.currentEmployment;

    const form = useForm({
        fullName: profile.fullName ?? '',
        phone: profile.phone ?? '',
        address: profile.address ?? '',
        companySelection: employment?.companyId
            ? String(employment.companyId)
            : employment?.companyName
              ? OTHER_COMPANY_OPTION
              : '',
        companyNameOther: employment?.companyId ? '' : (employment?.companyName ?? ''),
        position: employment?.position ?? '',
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.patch('/profil', { preserveScroll: true });
    }

    const region = profile.region;
    const identity = [
        ['No. Rekam Medis', profile.medicalRecordNumber],
        ['NIK', profile.nik],
        ['Tempat, tanggal lahir', [profile.birthPlace, formatLongDate(profile.birthDate)].filter(Boolean).join(', ')],
        ['Jenis kelamin', profile.gender === 'L' ? 'Laki-laki' : profile.gender === 'P' ? 'Perempuan' : '-'],
        ['Kewarganegaraan', profile.nationality],
        ['Wilayah', [region?.villageName, region?.districtName, region?.regencyName, region?.provinceName].filter(Boolean).join(', ')],
        ['Email', profile.account?.email],
        ['Status email', profile.account?.emailVerified ? 'Terverifikasi' : 'Belum terverifikasi'],
    ];

    return (
        <PatientLayout className="bg-surface px-4 py-8 sm:px-6 sm:py-12">
            <Head title="Profil Pasien" />

            <div className="mx-auto max-w-3xl space-y-6">
                <div className="rounded-2xl bg-gradient-to-r from-navy to-[#1C5488] px-6 py-8 text-white shadow-sm sm:px-9">
                    <p className="text-xs font-bold tracking-[0.2em] text-[#83D8D4]">PROFIL PASIEN</p>
                    <h1 className="mt-3 text-3xl font-bold tracking-tight">{profile.fullName}</h1>
                    <p className="mt-2 text-sm text-blue-100">No. RM {profile.medicalRecordNumber ?? '-'}</p>
                    <Link
                        href="/tujuan"
                        className="mt-6 inline-flex rounded-xl bg-white px-5 py-3 text-sm font-semibold text-navy transition hover:bg-primary-soft"
                    >
                        Buat Kunjungan Baru
                    </Link>
                </div>

                <FormSection icon={UserRound} title="Data Identitas" description="Data identitas hanya dapat diubah oleh petugas klinik">
                    <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        {identity.map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-xs text-slate-500">{label}</dt>
                                <dd className="mt-0.5 font-medium text-navy">{value || '-'}</dd>
                            </div>
                        ))}
                    </dl>
                </FormSection>

                <PhotoSection photo={photo} />

                <form onSubmit={handleSubmit} className="space-y-6">
                    <FormSection icon={Phone} title="Kontak & Alamat" description="Data yang dapat Anda perbarui sendiri">
                        <FormField id="fullName" label="Nama Lengkap" error={form.errors.fullName}>
                            <input
                                id="fullName"
                                value={form.data.fullName}
                                onChange={(event) => form.setData('fullName', event.target.value)}
                                className={inputClass(form.errors.fullName)}
                            />
                        </FormField>

                        <FormField id="phone" label="Nomor Telepon / WhatsApp" error={form.errors.phone}>
                            <input
                                id="phone"
                                type="tel"
                                value={form.data.phone}
                                onChange={(event) => form.setData('phone', event.target.value)}
                                className={inputClass(form.errors.phone)}
                            />
                        </FormField>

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

                    <FormSection icon={BriefcaseBusiness} title="Informasi Perusahaan" description="Perusahaan tempat Anda bekerja saat ini">
                        <CompanySelect
                            companies={companies}
                            value={form.data.companySelection}
                            otherName={form.data.companyNameOther}
                            onChange={(value) => form.setData('companySelection', value)}
                            onOtherNameChange={(value) => form.setData('companyNameOther', value)}
                            error={form.errors.companySelection}
                            otherError={form.errors.companyNameOther}
                        />

                        <FormField id="position" label="Posisi / Jabatan" error={form.errors.position}>
                            <input
                                id="position"
                                value={form.data.position}
                                onChange={(event) => form.setData('position', event.target.value)}
                                className={inputClass(form.errors.position)}
                            />
                        </FormField>
                    </FormSection>

                    <button
                        type="submit"
                        disabled={form.processing || !form.isDirty}
                        className="flex w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 py-4 text-sm font-semibold text-white transition hover:bg-[#21669F] disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        {form.processing && <LoaderCircle size={18} className="animate-spin" />}
                        Simpan Perubahan
                    </button>
                </form>

                <FormSection icon={CalendarClock} title="Riwayat Kunjungan" description="10 kunjungan terakhir Anda">
                    {visits.length === 0 ? (
                        <p className="text-sm text-slate-500">Belum ada kunjungan.</p>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {visits.map((visit) => {
                                const isWaitingConsent = visit.status === 'WAITING_CONSENT';

                                return (
                                    <li key={visit.id} className="flex items-center justify-between gap-3 py-3 text-sm">
                                        <div>
                                            <p className="font-semibold text-navy">
                                                {visit.purpose === 'MCU' ? 'Medical Check Up' : 'Pelayanan Umum'}
                                                {visit.queue_number && ` · ${visit.queue_number}`}
                                            </p>
                                            <p className="text-xs text-slate-500">
                                                {formatLongDate(visit.visit_date)} · {statusLabels[visit.status] ?? visit.status}
                                            </p>
                                        </div>
                                        <Link
                                            href={withVisitId(isWaitingConsent ? '/consent' : '/antrian', visit.id)}
                                            className="shrink-0 font-semibold text-primary hover:underline"
                                        >
                                            {isWaitingConsent ? 'Lanjutkan persetujuan' : 'Lihat antrean'}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </FormSection>
            </div>
        </PatientLayout>
    );
}

/** Foto wajah terakhir (baca saja). Foto diambil lewat kamera saat membuat kunjungan di halaman Tujuan Kunjungan. */
function PhotoSection({ photo }: { photo: string | null }) {
    return (
        <FormSection icon={Camera} title="Foto Wajah" description="Foto diambil lewat kamera setiap kali Anda membuat kunjungan, sebelum memilih tujuan kunjungan.">
            <div className="flex h-28 w-28 items-center justify-center overflow-hidden rounded-xl border border-line bg-surface">
                {photo ? <img src={photo} alt="Foto wajah Anda" className="h-full w-full object-cover" /> : <Camera size={28} className="text-slate-300" />}
            </div>
        </FormSection>
    );
}
