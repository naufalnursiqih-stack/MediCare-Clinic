import { Link, router, usePage } from '@inertiajs/react';
import { ClipboardCheck, Pencil, Trash2 } from 'lucide-react';

import { DetailList, Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass, canManage } from '@/lib/cms';
import { formatDateTime, formatLongDate } from '@/lib/utils';
import type { Patient } from '@/types/api';

type PatientShowProps = {
    patient: Patient;
};

/** Nilai yang bisa dibaca dari baris histori perusahaan (bentuk belum dicontohkan di OpenAPI). */
function historyText(row: Record<string, unknown>, keys: string[]): string {
    const value = keys.map((key) => row[key]).find((item) => item !== undefined && item !== null && item !== '');

    return value === undefined ? '-' : String(value);
}

export default function PatientShow({ patient }: PatientShowProps) {
    const { cms, staffRole } = usePage().props.auth;
    const isManager = canManage(cms?.role);
    const region = patient.region;
    const histories = (patient.employmentHistories ??
        (patient as unknown as { companyHistories?: Record<string, unknown>[] }).companyHistories ??
        []) as Record<string, unknown>[];

    return (
        <CmsLayout
            title={patient.fullName}
            description={`No. RM ${patient.medicalRecordNumber ?? '-'}`}
            actions={
                <>
                    <Link href="/cms/patients" className={buttonClass.secondary}>
                        Kembali
                    </Link>
                    {staffRole === 'super_user' && (
                        <button
                            type="button"
                            onClick={() => {
                                const reason = window.prompt(
                                    `Pindahkan ${patient.fullName ?? 'pasien ini'} ke Sampah?\n\nPasien disembunyikan dari daftar, pencarian, dan pendaftaran, dan bisa dipulihkan dari menu Sampah Pasien. Isi alasan (mis. data uji, pasien ganda):`,
                                );

                                if (reason && reason.trim().length >= 3) {
                                    router.post(`/cms/patients/${patient.id}/sampah`, { reason: reason.trim() });
                                } else if (reason !== null) {
                                    window.alert('Alasan minimal 3 huruf.');
                                }
                            }}
                            className={buttonClass.danger}
                        >
                            <Trash2 size={16} />
                            Pindahkan ke Sampah
                        </button>
                    )}
                    {isManager && (
                        <Link href={`/cms/patients/${patient.id}/edit`} className={buttonClass.secondary}>
                            <Pencil size={16} />
                            Ubah
                        </Link>
                    )}
                    {staffRole !== 'poli_mcu' && (
                        <Link href={`/cms/front-office/pendaftaran?patient=${patient.id}`} className={buttonClass.primary}>
                            <ClipboardCheck size={16} />
                            Buat kunjungan
                        </Link>
                    )}
                </>
            }
        >
            <div className="space-y-6">
                <Panel title="Identitas">
                    <DetailList
                        items={[
                            ['NIK', patient.nik],
                            ['Tempat, tanggal lahir', [patient.birthPlace, formatLongDate(patient.birthDate)].filter(Boolean).join(', ')],
                            ['Jenis kelamin', patient.gender === 'L' ? 'Laki-laki' : patient.gender === 'P' ? 'Perempuan' : '-'],
                            ['Kewarganegaraan', patient.nationality],
                            ['Telepon', patient.phone],
                            ['Alamat', patient.address],
                            ['Wilayah', [region?.villageName, region?.districtName, region?.regencyName, region?.provinceName].filter(Boolean).join(', ')],
                        ]}
                    />
                </Panel>

                <div className="grid gap-4 sm:gap-6 lg:grid-cols-2">
                    <Panel title="Akun Portal Pasien">
                        {patient.account ? (
                            <DetailList
                                items={[
                                    ['Email', patient.account.email],
                                    ['Status', patient.account.status],
                                    ['Email terverifikasi', patient.account.emailVerified ? 'Ya' : 'Belum'],
                                    ['Waktu verifikasi', formatDateTime(patient.account.emailVerifiedAt)],
                                ]}
                            />
                        ) : (
                            <p className="text-sm text-slate-500">Pasien belum memiliki akun portal.</p>
                        )}
                    </Panel>

                    <Panel title="Pekerjaan Saat Ini">
                        <DetailList
                            items={[
                                ['Perusahaan', patient.currentEmployment?.companyName],
                                ['Kode perusahaan', patient.currentEmployment?.companyCode],
                                ['Status kerja sama', patient.currentEmployment ? (patient.currentEmployment.isMou ? 'MOU' : 'Non-MOU') : '-'],
                                ['Posisi', patient.currentEmployment?.position],
                            ]}
                        />
                    </Panel>
                </div>

                <Panel title="Histori Perusahaan">
                    {histories.length === 0 ? (
                        <p className="text-sm text-slate-500">Belum ada histori perusahaan.</p>
                    ) : (
                        <ul className="divide-y divide-slate-100 text-sm">
                            {histories.map((row, index) => (
                                <li key={index} className="flex flex-wrap justify-between gap-3 py-3">
                                    <div>
                                        <p className="font-semibold text-navy">{historyText(row, ['companyName', 'name'])}</p>
                                        <p className="text-xs text-slate-500">{historyText(row, ['position'])}</p>
                                    </div>
                                    <p className="text-xs text-slate-500">
                                        {historyText(row, ['startDate', 'startedAt', 'createdAt'])} – {historyText(row, ['endDate', 'endedAt'])}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
        </CmsLayout>
    );
}
