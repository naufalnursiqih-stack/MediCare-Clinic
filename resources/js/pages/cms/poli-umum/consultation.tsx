import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, LoaderCircle, PlayCircle } from 'lucide-react';
import type { FormEvent } from 'react';

import { AnthropometrySummary } from '@/components/cms/anthropometry';
import { QueueNumber, RequirementTag } from '@/components/cms/clinic-ui';
import { DetailList, Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { genderLabel } from '@/lib/clinic';
import { cn, formatCurrency, formatLongDate } from '@/lib/utils';
import type { Measurements, Visit } from '@/types/clinic';

type ConsultationData = {
    complaint: string;
    illness_history: string;
    physical_exam: string;
    diagnosis: string;
    therapy: string;
    prescription: string;
    notes: string;
};

type HistoryItem = { date: string; diagnosis: string; therapy: string | null; prescription: string | null; examinedBy: string | null };

type ConsultationProps = {
    visit: Visit;
    photo: string | null;
    measurements: Measurements | null;
    measuredBy: string | null;
    consultation: ConsultationData;
    examinedBy: string | null;
    history: HistoryItem[];
};

type FieldConfig = { name: keyof ConsultationData; label: string; rows: number; required: boolean; placeholder: string };

/** Susunan SOAP sederhana: Subjektif (keluhan, riwayat) → Objektif (fisik) → Assessment (diagnosis) → Plan (tindakan, resep). */
const sections: { title: string; fields: FieldConfig[] }[] = [
    {
        title: 'Anamnesis',
        fields: [
            { name: 'complaint', label: 'Keluhan utama', rows: 2, required: true, placeholder: 'Contoh: demam dan batuk sejak 3 hari' },
            { name: 'illness_history', label: 'Riwayat penyakit sekarang / dahulu, alergi', rows: 3, required: false, placeholder: 'Riwayat penyakit, obat yang sudah diminum, alergi obat' },
        ],
    },
    {
        title: 'Pemeriksaan',
        fields: [{ name: 'physical_exam', label: 'Pemeriksaan fisik', rows: 4, required: false, placeholder: 'Keadaan umum, kepala-leher, thorax, abdomen, ekstremitas' }],
    },
    {
        title: 'Diagnosis & tatalaksana',
        fields: [
            { name: 'diagnosis', label: 'Diagnosis', rows: 1, required: true, placeholder: 'Contoh: ISPA (J06.9)' },
            { name: 'therapy', label: 'Tindakan & edukasi', rows: 3, required: false, placeholder: 'Tindakan yang diberikan, edukasi, anjuran istirahat' },
            { name: 'prescription', label: 'Resep obat', rows: 4, required: false, placeholder: 'Contoh: Paracetamol 500 mg 3x1 tab (10 tab)' },
            { name: 'notes', label: 'Catatan / rujukan', rows: 2, required: false, placeholder: 'Rujukan, surat sakit, atau jadwal kontrol' },
        ],
    },
];

/**
 * Pemeriksaan dokter Poli Umum untuk kunjungan Pelayanan Umum.
 * Antropometri & tanda vital sudah diukur Front Office dan hanya ditampilkan di sini.
 */
export default function Consultation({ visit, photo, measurements, measuredBy, consultation, examinedBy, history }: ConsultationProps) {
    const form = useForm<ConsultationData>(consultation);
    const isDone = visit.status === 'DONE';
    // Membuka halaman tidak mengubah status: pemeriksaan dimulai lewat tombol.
    const isWaiting = visit.status === 'WAITING';

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put(`/cms/poli-umum/pemeriksaan/${visit.id}`, { preserveScroll: true });
    }

    return (
        <CmsLayout
            title="Pemeriksaan Poli Umum"
            description="Isi anamnesis, pemeriksaan, diagnosis, dan tatalaksana. Tanda vital diukur Front Office saat registrasi."
            actions={
                <Link href="/cms/poli-umum" className={buttonClass.secondary}>
                    <ArrowLeft size={16} />
                    Antrean Poli Umum
                </Link>
            }
        >
            {isWaiting && (
                <div className="mb-4 flex flex-col gap-3 rounded-xl border border-primary/30 bg-primary-soft px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-sm text-navy">
                        Pasien belum dipanggil. Tekan <b>Mulai periksa</b> saat pasien sudah di ruang dokter.
                    </p>
                    <button type="button" onClick={() => router.post(`/cms/poli-umum/pemeriksaan/${visit.id}/mulai`, {}, { preserveScroll: true })} className={cn(buttonClass.primary, 'shrink-0')}>
                        <PlayCircle size={16} />
                        Mulai periksa
                    </button>
                </div>
            )}
            <div className="grid grid-cols-1 gap-4 sm:gap-6 xl:grid-cols-[300px_minmax(0,1fr)]">
                <aside className="space-y-6 xl:sticky xl:top-6 xl:self-start">
                    <Panel>
                        <div className="flex gap-3">
                            {photo && <img src={photo} alt={`Foto ${visit.patient.name}`} className="h-16 w-16 shrink-0 rounded-xl object-cover" />}
                            <div className="min-w-0">
                                <p className="text-lg font-bold text-navy">{visit.patient.name}</p>
                                <p className="text-xs text-slate-500">
                                    RM {visit.patient.medicalRecordNumber ?? '-'} · {visit.patient.age ?? '-'} th · {genderLabel(visit.patient.gender)}
                                </p>
                            </div>
                        </div>
                        <div className="my-3 flex flex-wrap gap-2">
                            <QueueNumber value={visit.queueNumber} purpose={visit.purpose} />
                            <span className="rounded-full bg-primary-soft px-2.5 py-1 text-xs font-semibold text-primary">{visit.purposeLabel}</span>
                        </div>
                        <DetailList
                            items={[
                                ['No. HP', visit.patient.phone],
                                ['Perusahaan', visit.patient.companyName ?? 'Umum'],
                                ['Tarif konsultasi', visit.consultationFee !== null ? formatCurrency(visit.consultationFee) : '-'],
                            ]}
                        />
                    </Panel>

                    <Panel title="Tanda vital (Front Office)">
                        <AnthropometrySummary
                            data={measurements}
                            gender={visit.patient.gender}
                            measuredBy={measuredBy}
                            emptyMessage="Tanda vital belum diukur. Minta Front Office mengisinya dari menu Antrian & Routing."
                        />
                    </Panel>

                    <Panel title="Riwayat Poli Umum">
                        {history.length === 0 ? (
                            <p className="text-sm text-slate-500">Belum ada kunjungan Poli Umum sebelumnya.</p>
                        ) : (
                            <ul className="space-y-3">
                                {history.map((item) => (
                                    <li key={`${item.date}-${item.diagnosis}`} className="border-b border-dashed border-line pb-3 text-sm last:border-0 last:pb-0">
                                        <p className="text-xs text-slate-500">{formatLongDate(item.date)}</p>
                                        <p className="font-semibold text-navy">{item.diagnosis}</p>
                                        {item.prescription && <p className="mt-1 text-xs whitespace-pre-line text-slate-600">{item.prescription}</p>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </aside>

                <form onSubmit={handleSubmit} className="space-y-6">
                    {isDone && (
                        <div className="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                            <CheckCircle2 size={19} className="mt-0.5 shrink-0" />
                            <p>Pemeriksaan sudah disimpan{examinedBy ? ` oleh ${examinedBy}` : ''}. Perubahan akan memperbarui catatan ini.</p>
                        </div>
                    )}

                    {sections.map((section) => (
                        <Panel key={section.title} title={section.title}>
                            <div className="space-y-4">
                                {section.fields.map((field) => (
                                    <FormField
                                        key={field.name}
                                        id={field.name}
                                        label={
                                            <>
                                                {field.label}
                                                <RequirementTag optional={!field.required} />
                                            </>
                                        }
                                        error={form.errors[field.name]}
                                    >
                                        {field.rows === 1 ? (
                                            <input
                                                id={field.name}
                                                value={form.data[field.name]}
                                                onChange={(event) => form.setData(field.name, event.target.value)}
                                                placeholder={field.placeholder}
                                                className={inputClass(form.errors[field.name])}
                                            />
                                        ) : (
                                            <textarea
                                                id={field.name}
                                                rows={field.rows}
                                                value={form.data[field.name]}
                                                onChange={(event) => form.setData(field.name, event.target.value)}
                                                placeholder={field.placeholder}
                                                className={inputClass(form.errors[field.name])}
                                            />
                                        )}
                                    </FormField>
                                ))}
                            </div>
                        </Panel>
                    ))}

                    <button type="submit" disabled={form.processing || isWaiting} className={cn(buttonClass.primary, 'w-full py-3')}>
                        {form.processing ? <LoaderCircle size={17} className="animate-spin" /> : <CheckCircle2 size={17} />}
                        {isDone ? 'Perbarui pemeriksaan' : 'Simpan & selesai'}
                    </button>
                </form>
            </div>
        </CmsLayout>
    );
}
