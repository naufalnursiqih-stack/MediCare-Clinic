import { router } from '@inertiajs/react';
import { RotateCcw, Trash2 } from 'lucide-react';

import { EmptyState } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { cn, formatDateTime } from '@/lib/utils';

type TrashedPatientRow = {
    patientId: number;
    name: string | null;
    medicalRecordNumber: string | null;
    reason: string;
    trashedBy: string | null;
    trashedAt: string;
    purgedAt: string | null;
    visits: number;
    invoicedVisits: number;
};

type PatientTrashProps = {
    patients: TrashedPatientRow[];
    confirmWord: string;
    nikToRelease?: number;
};

/**
 * Sampah Pasien (Super User): pasien disembunyikan dari daftar, pencarian, dan pendaftaran.
 * Bisa dipulihkan, atau riwayat kunjungan & transaksinya dihapus permanen (untuk data uji/ganda).
 */
export default function PatientTrash({ patients, confirmWord, nikToRelease = 0 }: PatientTrashProps) {
    function purge(patient: TrashedPatientRow) {
        const typed = window.prompt(
            `Hapus permanen riwayat ${patient.name ?? 'pasien ini'}?\n\n${patient.visits} kunjungan beserta hasil pemeriksaan, consent, sertifikat, dan kwitansinya akan dihapus, pasien tidak akan muncul lagi di aplikasi, NIK-nya dilepas agar bisa dipakai daftar lagi, dan semua ini TIDAK BISA dikembalikan.\n\nKetik ${confirmWord} untuk melanjutkan:`,
        );

        if (typed === null) return;
        router.delete(`/cms/sampah-pasien/${patient.patientId}`, { data: { confirm: typed.trim() }, preserveScroll: true });
    }

    const waiting = patients;

    function row(patient: TrashedPatientRow) {
        return (
            <li key={patient.patientId} className="flex flex-col gap-3 py-4 sm:flex-row sm:items-center">
                <div className="min-w-0 flex-1">
                    <p className="font-semibold text-navy">
                        {patient.name ?? `Pasien #${patient.patientId}`}
                        {patient.medicalRecordNumber && <span className="ml-2 font-mono text-xs text-slate-500">{patient.medicalRecordNumber}</span>}
                    </p>
                    <p className="text-sm text-slate-600">Alasan: {patient.reason}</p>
                    <p className="text-xs text-slate-500">
                        Dipindahkan {formatDateTime(patient.trashedAt)} oleh {patient.trashedBy ?? '-'} ·{' '}
                        {patient.purgedAt ? (
                            <span className="font-semibold text-red-600">riwayat dihapus permanen {formatDateTime(patient.purgedAt)}</span>
                        ) : (
                            <>
                                {patient.visits} kunjungan tersimpan
                                {patient.invoicedVisits > 0 && <span className="text-amber-700"> · {patient.invoicedVisits} sudah masuk invoice perusahaan</span>}
                            </>
                        )}
                    </p>
                </div>
                <div className="flex shrink-0 gap-2">
                    <button type="button" onClick={() => router.post(`/cms/sampah-pasien/${patient.patientId}/pulihkan`, {}, { preserveScroll: true })} className={cn(buttonClass.secondary, 'px-3 py-2')}>
                        <RotateCcw size={14} />
                        Pulihkan
                    </button>
                    {!patient.purgedAt && (
                        <button type="button" onClick={() => purge(patient)} className={cn(buttonClass.danger, 'px-3 py-2')}>
                            <Trash2 size={14} />
                            Hapus permanen
                        </button>
                    )}
                </div>
            </li>
        );
    }

    return (
        <CmsLayout
            title="Sampah Pasien"
            description="Pasien di sini tidak tampil di daftar pasien, pencarian, maupun pendaftaran. Hapus permanen hanya untuk data uji atau data ganda."
        >
            {nikToRelease > 0 && (
                <div className="mb-6 flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 sm:flex-row sm:items-center">
                    <p className="flex-1">
                        {nikToRelease} pasien yang sudah dihapus permanen masih memegang NIK di backend, sehingga NIK tersebut ditolak saat mendaftar lagi. Lepaskan NIK agar bisa dipakai
                        daftar ulang (NIK asli tetap dicatat di aplikasi).
                    </p>
                    <button type="button" onClick={() => router.post('/cms/sampah-pasien/lepas-nik', {}, { preserveScroll: true })} className={cn(buttonClass.secondary, 'shrink-0 px-3 py-2')}>
                        Lepaskan NIK
                    </button>
                </div>
            )}

            <Panel>
                {waiting.length === 0 ? <EmptyState>Sampah kosong.</EmptyState> : <ul className="divide-y divide-slate-100">{waiting.map(row)}</ul>}
            </Panel>

        </CmsLayout>
    );
}
