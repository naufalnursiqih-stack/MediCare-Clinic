import { Link, router, useForm } from '@inertiajs/react';
import { ChevronRight, ClipboardCheck, LoaderCircle, Search, Smartphone, UserPlus } from 'lucide-react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';

import { AutoBox, EmptyState, QueueNumber, Segmented } from '@/components/cms/clinic-ui';
import { DetailList, Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { genderLabel } from '@/lib/clinic';
import { cn, formatCurrency, formatLongDate } from '@/lib/utils';
import type { Patient } from '@/types/api';
import type { Option, PackageOption, Visit, VisitPurpose, WorkArea } from '@/types/clinic';

type RegistrationProps = {
    search: string;
    searchResults: Patient[];
    portalVisits: Visit[];
    portalVisit: Visit | null;
    patient: Patient | null;
    packageOptions: { contracted: boolean; options: PackageOption[] } | null;
    mcuTypes: Option[];
    controlPolis: string[];
};

const purposeOptions: { value: VisitPurpose; label: string }[] = [
    { value: 'MCU', label: 'MCU' },
    { value: 'GENERAL', label: 'Berobat' },
    { value: 'CONTROL', label: 'Kontrol' },
];

/**
 * Pendaftaran pasien: cari pasien → data kunjungan → slip antrean.
 * Pasien yang sudah mengisi persetujuan dari portal cukup diverifikasi.
 */
export default function Registration({ search, searchResults, portalVisits, portalVisit, patient, packageOptions, mcuTypes, controlPolis }: RegistrationProps) {
    return (
        <CmsLayout
            title="Pendaftaran Pasien"
            description="Satu layar untuk pasien lama & baru. Paket MCU, harga kontrak, dan stasiun pemeriksaan disiapkan otomatis."
            actions={
                <Link href="/cms/patients/create" className={buttonClass.secondary}>
                    <UserPlus size={16} />
                    Pasien baru
                </Link>
            }
        >
            <div className="grid gap-6 xl:grid-cols-[1fr_1.15fr]">
                <div className="space-y-6">
                    <PatientSearch search={search} results={searchResults} selectedId={patient?.id ?? null} />
                    <PortalVisits visits={portalVisits} selectedId={portalVisit?.id ?? null} />
                    {patient && <PatientSummary patient={patient} />}
                </div>

                {patient ? (
                    <VisitForm
                        key={`${patient.id}-${portalVisit?.id ?? 'new'}`}
                        patient={patient}
                        portalVisit={portalVisit}
                        packageOptions={packageOptions}
                        mcuTypes={mcuTypes}
                        controlPolis={controlPolis}
                    />
                ) : (
                    <Panel>
                        <EmptyState>
                            Pilih pasien dari hasil pencarian atau dari daftar portal.
                            <br />
                            Paket, stasiun, dan nomor antrean akan disiapkan otomatis.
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
            <p className="-mt-2 mb-3 text-xs text-slate-500">Sudah mengisi persetujuan & tanda tangan. Pilih untuk verifikasi data dan paket.</p>
            <ul className="divide-y divide-slate-100">
                {visits.map((visit) => (
                    <li key={visit.id}>
                        <Link
                            href={`/cms/front-office/pendaftaran?visit=${visit.id}`}
                            preserveScroll
                            className={cn('flex items-center gap-3 rounded-lg px-2 py-3 text-sm transition hover:bg-surface', selectedId === visit.id && 'bg-primary-soft')}
                        >
                            <Smartphone size={16} className="text-accent-dark" />
                            <QueueNumber value={visit.queueNumber} purpose={visit.purpose} />
                            <span className="min-w-0 flex-1 font-semibold text-navy">{visit.patient.name}</span>
                            <span className="text-xs text-slate-500">{visit.purposeLabel}</span>
                        </Link>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}

function PatientSummary({ patient }: { patient: Patient }) {
    return (
        <Panel
            title={patient.fullName}
            actions={
                <Link href={`/cms/patients/${patient.id}/edit`} className={buttonClass.secondary}>
                    Ubah data
                </Link>
            }
        >
            <DetailList
                items={[
                    ['No. RM', patient.medicalRecordNumber],
                    ['NIK', patient.nik],
                    ['Umur / JK', `${patient.birthDate ? formatLongDate(patient.birthDate) : '-'} · ${genderLabel(patient.gender)}`],
                    ['No. HP', patient.phone],
                    ['Perusahaan', patient.currentEmployment?.companyName ?? 'Umum'],
                    ['Jabatan', patient.currentEmployment?.position],
                ]}
            />
        </Panel>
    );
}

type VisitFormProps = {
    patient: Patient;
    portalVisit: Visit | null;
    packageOptions: RegistrationProps['packageOptions'];
    mcuTypes: Option[];
    controlPolis: string[];
};

function VisitForm({ patient, portalVisit, packageOptions, mcuTypes, controlPolis }: VisitFormProps) {
    const options = packageOptions?.options ?? [];

    const form = useForm({
        patient_id: patient.id,
        purpose: (portalVisit?.purpose ?? 'MCU') as VisitPurpose,
        mcu_type: 'ANNUAL',
        mcu_package_id: options[0] ? String(options[0].id) : '',
        destination_poli: controlPolis[0],
        complaint: '',
        work_area: (portalVisit?.patient.workArea ?? 'SURFACE') as WorkArea,
    });

    const selected = options.find((option) => String(option.id) === form.data.mcu_package_id);
    const companyName = patient.currentEmployment?.companyName;

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(portalVisit ? `/cms/front-office/pendaftaran/${portalVisit.id}/verifikasi` : '/cms/front-office/pendaftaran');
    }

    return (
        <form onSubmit={handleSubmit}>
            <Panel title={portalVisit ? `Verifikasi kunjungan portal · ${portalVisit.queueNumber}` : 'Data kunjungan'}>
                <div className="space-y-5">
                    <FormField id="purpose" label="Jenis kunjungan" error={form.errors.purpose}>
                        <Segmented value={form.data.purpose} options={purposeOptions} onChange={(value) => form.setData('purpose', value)} />
                    </FormField>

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

                    {form.data.purpose === 'MCU' && (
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
                                <select
                                    id="mcu_package_id"
                                    value={form.data.mcu_package_id}
                                    onChange={(event) => form.setData('mcu_package_id', event.target.value)}
                                    className={inputClass(form.errors.mcu_package_id)}
                                >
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
                    )}

                    {form.data.purpose === 'GENERAL' && (
                        <FormField id="complaint" label="Keluhan utama" error={form.errors.complaint}>
                            <textarea
                                id="complaint"
                                rows={3}
                                value={form.data.complaint}
                                onChange={(event) => form.setData('complaint', event.target.value)}
                                placeholder="mis. Nyeri dada saat aktivitas, sejak 2 hari"
                                className={inputClass(form.errors.complaint)}
                            />
                            <div className="flex flex-wrap gap-2">
                                {['Demam', 'Nyeri pinggang', 'Luka kerja', 'Sesak napas', 'Pusing / tensi tinggi', 'Iritasi mata'].map((tag) => (
                                    <button
                                        key={tag}
                                        type="button"
                                        onClick={() => form.setData('complaint', form.data.complaint ? `${form.data.complaint}, ${tag}` : tag)}
                                        className="rounded-full border border-line px-3 py-1 text-xs text-slate-600 hover:border-primary"
                                    >
                                        + {tag}
                                    </button>
                                ))}
                            </div>
                        </FormField>
                    )}

                    {form.data.purpose === 'CONTROL' && (
                        <FormField id="destination_poli" label="Poli tujuan" error={form.errors.destination_poli}>
                            <select
                                id="destination_poli"
                                value={form.data.destination_poli}
                                onChange={(event) => form.setData('destination_poli', event.target.value)}
                                className={inputClass(form.errors.destination_poli)}
                            >
                                {controlPolis.map((poli) => (
                                    <option key={poli}>{poli}</option>
                                ))}
                            </select>
                        </FormField>
                    )}

                    <div>
                        <p className="mb-2 text-sm font-semibold text-navy">Disiapkan otomatis</p>
                        <AutoBox
                            rows={[
                                ['Nomor antrean', portalVisit?.queueNumber ?? 'dibuat saat disimpan'],
                                ...(form.data.purpose === 'MCU'
                                    ? ([
                                          [
                                              'Harga paket',
                                              selected ? (
                                                  <span>
                                                      {selected.price !== selected.normalPrice && (
                                                          <s className="mr-2 font-normal text-slate-400">{formatCurrency(selected.normalPrice)}</s>
                                                      )}
                                                      {formatCurrency(selected.price)}
                                                  </span>
                                              ) : (
                                                  '-'
                                              ),
                                          ],
                                          ['Penagihan', companyName ? `Invoice ke ${companyName}` : 'Pribadi'],
                                          ['Stasiun pemeriksaan', 'Disusun dari isi paket'],
                                      ] as [string, ReactNode][])
                                    : ([['Penjamin', companyName ? `Perusahaan · ${companyName}` : 'Pribadi / Umum']] as [string, ReactNode][])),
                            ]}
                        />
                    </div>

                    <button type="submit" disabled={form.processing} className={cn(buttonClass.primary, 'w-full py-3')}>
                        {form.processing ? <LoaderCircle size={17} className="animate-spin" /> : <ClipboardCheck size={17} />}
                        {portalVisit ? 'Verifikasi & cetak slip' : 'Daftarkan & cetak slip'}
                    </button>
                </div>
            </Panel>
        </form>
    );
}
