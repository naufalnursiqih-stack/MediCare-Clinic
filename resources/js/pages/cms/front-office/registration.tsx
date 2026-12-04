import { Link, router, useForm } from '@inertiajs/react';
import { ChevronRight, ClipboardCheck, LoaderCircle, Search, Smartphone, UserPlus } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';

import CameraCapture from '@/components/camera-capture';
import { AnthropometryFields } from '@/components/cms/anthropometry';
import { AutoBox, EmptyState, QueueNumber, RequirementTag, Segmented } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { genderLabel } from '@/lib/clinic';
import { cn, formatCurrency, formatLongDate } from '@/lib/utils';
import type { Patient } from '@/types/api';
import type { Measurements, Option, PackageOption, Visit, WorkArea } from '@/types/clinic';

type RegistrationProps = {
    search: string;
    searchResults: Patient[];
    portalVisits: Visit[];
    portalVisit: Visit | null;
    patient: Patient | null;
    photo: string | null;
    packageOptions: { contracted: boolean; options: PackageOption[] } | null;
    measurements: (Measurements & { heightFromPrevious: boolean }) | null;
    treadmill: { price: number; minAge: number; suggested: boolean };
    mcuTypes: Option[];
};

/**
 * Pendaftaran peserta MCU: cari pasien → data pasien terisi otomatis → antropometri & paket → slip antrean.
 * Pasien yang sudah mengisi persetujuan dari portal cukup diverifikasi.
 */
export default function Registration({ search, searchResults, portalVisits, portalVisit, patient, photo, packageOptions, measurements, treadmill, mcuTypes }: RegistrationProps) {
    return (
        <CmsLayout
            title="Pendaftaran Pasien"
            description="Data pasien terisi otomatis dari master pasien. Paket MCU, harga kontrak, dan stasiun pemeriksaan disiapkan otomatis."
            actions={
                <Link href="/cms/patients/create" className={buttonClass.secondary}>
                    <UserPlus size={16} />
                    Pasien baru
                </Link>
            }
        >
            <div className="grid gap-6 xl:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]">
                <div className="space-y-6">
                    <PatientSearch search={search} results={searchResults} selectedId={patient?.id ?? null} />
                    <PortalVisits visits={portalVisits} selectedId={portalVisit?.id ?? null} />
                    {patient && <PatientPhotoPanel patientId={patient.id} photo={photo} />}
                </div>

                {patient && measurements ? (
                    <VisitForm
                        key={`${patient.id}-${portalVisit?.id ?? 'new'}`}
                        patient={patient}
                        portalVisit={portalVisit}
                        packageOptions={packageOptions}
                        measurements={measurements}
                        treadmill={treadmill}
                        mcuTypes={mcuTypes}
                    />
                ) : (
                    <Panel>
                        <EmptyState>
                            Pilih pasien dari hasil pencarian atau dari daftar portal.
                            <br />
                            Data pasien, paket, stasiun, dan nomor antrean akan disiapkan otomatis.
                        </EmptyState>
                    </Panel>
                )}
            </div>
        </CmsLayout>
    );
}

/** Pencarian ke master pasien backend (nama, NIK, No. RM, atau No. HP). */
function PatientSearch({ search, results, selectedId }: { search: string; results: Patient[]; selectedId: number | null }) {
    const [keyword, setKeyword] = useState(search);
    const [isSearching, setIsSearching] = useState(false);

    useEffect(() => {
        if (keyword === search || (keyword.length > 0 && keyword.length < 3)) return;

        const timer = setTimeout(() => {
            router.get('/cms/front-office/pendaftaran', keyword ? { search: keyword } : {}, {
                preserveState: true,
                replace: true,
                onStart: () => setIsSearching(true),
                onFinish: () => setIsSearching(false),
            });
        }, 400);

        return () => clearTimeout(timer);
    }, [keyword, search]);

    return (
        <Panel title="Cari pasien">
            <div className="relative">
                {isSearching ? (
                    <LoaderCircle size={18} className="absolute top-1/2 left-4 -translate-y-1/2 animate-spin text-muted-icon" />
                ) : (
                    <Search size={18} className="absolute top-1/2 left-4 -translate-y-1/2 text-muted-icon" />
                )}
                <input
                    autoFocus
                    value={keyword}
                    onChange={(event) => setKeyword(event.target.value)}
                    placeholder="Minimal 3 huruf: nama, NIK, No. RM, atau No. HP"
                    className={inputClass(undefined, 'pl-11')}
                />
            </div>

            {search.length >= 3 && (
                <ul className="mt-3 divide-y divide-slate-100">
                    {results.length === 0 ? (
                        <li className="py-4 text-center text-sm text-slate-500">
                            Pasien tidak ditemukan.{' '}
                            <Link href="/cms/patients/create" className={buttonClass.link}>
                                Daftarkan pasien baru
                            </Link>
                        </li>
                    ) : (
                        results.map((result) => (
                            <li key={result.id}>
                                <Link
                                    href={`/cms/front-office/pendaftaran?patient=${result.id}&search=${encodeURIComponent(search)}`}
                                    preserveScroll
                                    className={cn('flex items-center gap-3 rounded-lg px-2 py-3 transition hover:bg-surface', selectedId === result.id && 'bg-primary-soft')}
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="font-semibold text-navy">{result.fullName}</p>
                                        <p className="text-xs text-slate-500">
                                            RM {result.medicalRecordNumber ?? '-'} · NIK {result.nik} · {result.currentEmployment?.companyName ?? 'Umum'}
                                        </p>
                                    </div>
                                    <ChevronRight size={16} className="text-slate-400" />
                                </Link>
                            </li>
                        ))
                    )}
                </ul>
            )}
        </Panel>
    );
}

/** Pasien yang sudah daftar & mengisi persetujuan lewat portal, tinggal diverifikasi. */
function PortalVisits({ visits, selectedId }: { visits: Visit[]; selectedId: string | null }) {
    if (visits.length === 0) return null;

    return (
        <Panel title={`Dari portal pasien hari ini (${visits.length})`}>
            <p className="-mt-2 mb-3 text-xs text-slate-500">Sudah mengisi persetujuan & tanda tangan. Pilih untuk verifikasi data, antropometri, dan paket.</p>
            <ul className="divide-y divide-slate-100">
                {visits.map((visit) => (
                    <li key={visit.id}>
                        <Link
                            href={`/cms/front-office/pendaftaran?visit=${visit.id}`}
                            preserveScroll
                            className={cn('flex items-center gap-3 rounded-lg px-2 py-3 text-sm transition hover:bg-surface', selectedId === visit.id && 'bg-primary-soft')}
                        >
                            <Smartphone size={16} className="text-accent-dark" />
                            <QueueNumber value={visit.queueNumber} />
                            <span className="min-w-0 flex-1 font-semibold text-navy">{visit.patient.name}</span>
                            <ChevronRight size={16} className="text-slate-400" />
                        </Link>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}

/** Foto wajah pasien dari kamera, dipakai di slip, verifikasi, dan Poli MCU. */
function PatientPhotoPanel({ patientId, photo }: { patientId: number; photo: string | null }) {
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string>();

    function save(dataUrl: string) {
        router.post(
            `/cms/patients/${patientId}/foto`,
            { photo: dataUrl },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onError: (errors) => setError(errors.photo ?? 'Foto gagal disimpan.'),
                onSuccess: () => setError(undefined),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <Panel title="Foto pasien">
            <CameraCapture photo={photo} onSave={save} saving={saving} error={error} />
        </Panel>
    );
}

type VisitFormProps = {
    patient: Patient;
    portalVisit: Visit | null;
    packageOptions: RegistrationProps['packageOptions'];
    measurements: NonNullable<RegistrationProps['measurements']>;
    treadmill: RegistrationProps['treadmill'];
    mcuTypes: Option[];
};

function VisitForm({ patient, portalVisit, packageOptions, measurements, treadmill, mcuTypes }: VisitFormProps) {
    const options = packageOptions?.options ?? [];
    const { heightFromPrevious, ...initialMeasurements } = measurements;

    const form = useForm({
        patient_id: patient.id,
        // Data pasien terisi otomatis dari master pasien; koreksi dikirim ke backend saat disimpan.
        fullName: patient.fullName ?? '',
        nik: patient.nik ?? '',
        phone: patient.phone ?? '',
        address: patient.address ?? '',
        position: patient.currentEmployment?.position ?? '',
        mcu_type: 'ANNUAL',
        mcu_package_id: options[0] ? String(options[0].id) : '',
        work_area: (portalVisit?.patient.workArea ?? 'SURFACE') as WorkArea,
        include_treadmill: treadmill.suggested,
        ...initialMeasurements,
    });

    const selected = options.find((option) => String(option.id) === form.data.mcu_package_id);
    const companyName = patient.currentEmployment?.companyName;
    const total = (selected?.price ?? 0) + (form.data.include_treadmill ? treadmill.price : 0);

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(portalVisit ? `/cms/front-office/pendaftaran/${portalVisit.id}/verifikasi` : '/cms/front-office/pendaftaran', { preserveScroll: true });
    }

    const text = (name: 'fullName' | 'nik' | 'phone' | 'position', label: string, optional = false) => (
        <FormField
            id={name}
            label={
                <>
                    {label}
                    <RequirementTag optional={optional} />
                </>
            }
            error={form.errors[name]}
        >
            <input id={name} value={form.data[name]} onChange={(event) => form.setData(name, event.target.value)} className={inputClass(form.errors[name])} />
        </FormField>
    );

    return (
        <form onSubmit={handleSubmit} className="space-y-6">
            <Panel title={portalVisit ? `Verifikasi kunjungan portal · ${portalVisit.queueNumber}` : 'Data pasien'}>
                <p className="-mt-2 mb-4 text-xs text-slate-500">Terisi otomatis dari master pasien. Periksa, lalu koreksi bila ada yang salah.</p>
                <div className="grid gap-4 sm:grid-cols-2">
                    {text('fullName', 'Nama lengkap')}
                    {text('nik', 'NIK')}
                    {text('phone', 'No. HP')}
                    {text('position', 'Jabatan', true)}
                    <div className="sm:col-span-2">
                        <FormField
                            id="address"
                            label={
                                <>
                                    Alamat
                                    <RequirementTag optional={false} />
                                </>
                            }
                            error={form.errors.address}
                        >
                            <textarea id="address" rows={2} value={form.data.address} onChange={(event) => form.setData('address', event.target.value)} className={inputClass(form.errors.address)} />
                        </FormField>
                    </div>
                </div>
                <AutoBox
                    className="mt-4"
                    rows={[
                        ['No. RM', patient.medicalRecordNumber ?? '-'],
                        ['Tanggal lahir · JK', `${patient.birthDate ? formatLongDate(patient.birthDate) : '-'} · ${genderLabel(patient.gender)}`],
                        ['Perusahaan', companyName ?? 'Umum'],
                    ]}
                />
            </Panel>

            <Panel title="Antropometri & tanda vital">
                <AnthropometryFields
                    data={form.data}
                    errors={form.errors}
                    onChange={(field, value) => form.setData(field, value)}
                    gender={patient.gender ?? null}
                    heightFromPrevious={heightFromPrevious}
                />
            </Panel>

            <Panel title="Paket MCU">
                <div className="space-y-5">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <FormField id="mcu_type" label="Jenis MCU" error={form.errors.mcu_type}>
                            <select id="mcu_type" value={form.data.mcu_type} onChange={(event) => form.setData('mcu_type', event.target.value)} className={inputClass(form.errors.mcu_type)}>
                                {mcuTypes.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </select>
                        </FormField>

                        <FormField id="mcu_package_id" label="Paket MCU" error={form.errors.mcu_package_id}>
                            <select id="mcu_package_id" value={form.data.mcu_package_id} onChange={(event) => form.setData('mcu_package_id', event.target.value)} className={inputClass(form.errors.mcu_package_id)}>
                                {options.length === 0 && <option value="">Belum ada paket aktif</option>}
                                {options.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                            </select>
                            <p className="text-xs text-slate-500">
                                {packageOptions?.contracted ? `Sesuai kontrak ${companyName}` : 'Perusahaan belum punya kontrak — paket umum'} · {genderLabel(patient.gender)}
                            </p>
                        </FormField>
                    </div>

                    <FormField id="work_area" label="Area kerja" error={form.errors.work_area}>
                        <Segmented
                            value={form.data.work_area}
                            options={[
                                { value: 'SURFACE', label: 'Surface' },
                                { value: 'UNDERGROUND', label: 'Underground' },
                            ]}
                            onChange={(value) => form.setData('work_area', value)}
                        />
                    </FormField>

                    <label className={cn('flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition', form.data.include_treadmill ? 'border-primary bg-primary-soft' : 'border-line')}>
                        <input type="checkbox" checked={form.data.include_treadmill} onChange={(event) => form.setData('include_treadmill', event.target.checked)} className="mt-0.5 h-4 w-4 accent-primary" />
                        <span className="flex-1 text-sm">
                            <span className="flex flex-wrap items-center justify-between gap-2 font-semibold text-navy">
                                Tambahan Treadmill
                                <span>{formatCurrency(treadmill.price)}</span>
                            </span>
                            <span className="mt-0.5 block text-xs text-slate-500">
                                {treadmill.suggested ? `Otomatis dicentang: umur ${treadmill.minAge} tahun ke atas.` : `Disarankan untuk umur ${treadmill.minAge} tahun ke atas.`} Tidak dikenai biaya bila paket sudah berisi treadmill.
                            </span>
                        </span>
                    </label>
                </div>
            </Panel>

            <Panel>
                <AutoBox
                    rows={[
                        ['Nomor antrean', portalVisit?.queueNumber ?? 'dibuat saat disimpan'],
                        [
                            'Harga paket',
                            selected ? (
                                <span>
                                    {selected.price !== selected.normalPrice && <s className="mr-2 font-normal text-slate-400">{formatCurrency(selected.normalPrice)}</s>}
                                    {formatCurrency(selected.price)}
                                </span>
                            ) : (
                                '-'
                            ),
                        ],
                        ['Treadmill', form.data.include_treadmill ? formatCurrency(treadmill.price) : 'Tidak'],
                        ['Total', formatCurrency(total)],
                        ['Penagihan', companyName ? `Invoice ke ${companyName}` : 'Pribadi'],
                        ['Stasiun pemeriksaan', 'Disusun dari isi paket'],
                    ]}
                />

                <button type="submit" disabled={form.processing} className={cn(buttonClass.primary, 'mt-5 w-full py-3')}>
                    {form.processing ? <LoaderCircle size={17} className="animate-spin" /> : <ClipboardCheck size={17} />}
                    {portalVisit ? 'Verifikasi & cetak slip' : 'Daftarkan & cetak slip'}
                </button>
            </Panel>
        </form>
    );
}
