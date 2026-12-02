import { Link, useForm } from '@inertiajs/react';
import { ChevronRight, Download, LoaderCircle, Upload, X } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';

import { EmptyState, ProgressBar, Segmented } from '@/components/cms/clinic-ui';
import { Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { cn, formatLongDate, localDate } from '@/lib/utils';
import type { Company } from '@/types/api';
import type { Option } from '@/types/clinic';

type Batch = {
    id: number;
    code: string;
    companyName: string;
    scheduledDate: string;
    mcuType: string;
    pic: string | null;
    total: number;
    arrived: number;
    status: 'Dijadwalkan' | 'Berlangsung' | 'Selesai';
};

type BatchIndexProps = {
    batches: Batch[];
    companies?: Company[];
    mcuTypes: Option[];
};

type Filter = 'ACTIVE' | 'TODAY' | 'Dijadwalkan' | 'Selesai' | 'ALL';

const statusColors: Record<Batch['status'], string> = {
    Dijadwalkan: 'bg-sky-50 text-sky-700',
    Berlangsung: 'bg-amber-50 text-amber-700',
    Selesai: 'bg-emerald-50 text-emerald-700',
};

/** Rombongan MCU: unggah daftar karyawan sekali, saat datang cukup klik Hadir. */
export default function BatchIndex({ batches, companies, mcuTypes }: BatchIndexProps) {
    const [filter, setFilter] = useState<Filter>('ACTIVE');
    const [isUploading, setIsUploading] = useState(false);
    const today = localDate();

    const rows = useMemo(
        () =>
            batches.filter((batch) => {
                if (filter === 'ALL') return true;
                if (filter === 'ACTIVE') return batch.status !== 'Selesai';
                if (filter === 'TODAY') return batch.scheduledDate === today;
                return batch.status === filter;
            }),
        [batches, filter, today],
    );

    return (
        <CmsLayout
            title="Rombongan MCU"
            description="Unggah daftar karyawan dari perusahaan — tanggal lahir & jenis kelamin dibaca dari NIK, paket dipilih dari kontrak perusahaan. Saat peserta datang, cukup klik Hadir."
            actions={
                <>
                    <a href="/cms/front-office/rombongan/template" className={buttonClass.secondary}>
                        <Download size={16} />
                        Template file
                    </a>
                    <button type="button" onClick={() => setIsUploading(true)} className={buttonClass.primary}>
                        <Upload size={16} />
                        Unggah rombongan
                    </button>
                </>
            }
        >
            {isUploading && <UploadForm companies={companies} mcuTypes={mcuTypes} onClose={() => setIsUploading(false)} />}

            <Panel>
                <div className="mb-4">
                    <Segmented
                        value={filter}
                        onChange={setFilter}
                        options={[
                            { value: 'ACTIVE', label: 'Aktif' },
                            { value: 'TODAY', label: 'Hari ini' },
                            { value: 'Dijadwalkan', label: 'Dijadwalkan' },
                            { value: 'Selesai', label: 'Selesai' },
                            { value: 'ALL', label: 'Semua' },
                        ]}
                    />
                </div>

                {rows.length === 0 ? (
                    <EmptyState>Belum ada rombongan. Klik “Unggah rombongan” untuk menambahkan.</EmptyState>
                ) : (
                    <ul className="divide-y divide-slate-100">
                        {rows.map((batch) => (
                            <li key={batch.id}>
                                <Link href={`/cms/front-office/rombongan/${batch.id}`} className="flex flex-wrap items-center gap-4 rounded-lg px-2 py-3 transition hover:bg-surface">
                                    <span className="w-28 font-mono text-xs text-slate-500">{batch.code}</span>
                                    <div className="min-w-0 flex-1">
                                        <p className="font-semibold text-navy">{batch.companyName}</p>
                                        <p className="text-xs text-slate-500">
                                            MCU {batch.mcuType}
                                            {batch.pic && ` · PIC ${batch.pic}`}
                                        </p>
                                    </div>
                                    <span className="w-36 text-sm text-slate-600">{batch.scheduledDate === today ? <b>Hari ini</b> : formatLongDate(batch.scheduledDate)}</span>
                                    <div className="w-40">
                                        <p className="text-sm font-semibold text-navy">
                                            {batch.arrived} / {batch.total} hadir
                                        </p>
                                        <ProgressBar value={batch.total ? (batch.arrived / batch.total) * 100 : 0} className="mt-1" />
                                    </div>
                                    <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', statusColors[batch.status])}>{batch.status}</span>
                                    <ChevronRight size={16} className="text-slate-400" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
        </CmsLayout>
    );
}

function UploadForm({ companies, mcuTypes, onClose }: { companies?: Company[]; mcuTypes: Option[]; onClose: () => void }) {
    const tomorrow = localDate(1);
    const form = useForm<{ company_id: string; company_name: string; scheduled_date: string; mcu_type: string; pic: string; file: File | null }>({
        company_id: '',
        company_name: '',
        scheduled_date: tomorrow,
        mcu_type: 'ANNUAL',
        pic: '',
        file: null,
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/cms/front-office/rombongan');
    }

    return (
        <form onSubmit={handleSubmit} className="mb-6">
            <Panel
                title="Unggah rombongan MCU"
                actions={
                    <button type="button" onClick={onClose} className="rounded-lg p-1 text-slate-400 hover:text-navy" aria-label="Tutup">
                        <X size={18} />
                    </button>
                }
            >
                <div className="grid gap-5 md:grid-cols-2">
                    <FormField id="company_id" label="Perusahaan" error={form.errors.company_id}>
                        <select
                            id="company_id"
                            value={form.data.company_id}
                            onChange={(event) => {
                                const company = companies?.find((item) => String(item.id) === event.target.value);
                                form.setData({ ...form.data, company_id: event.target.value, company_name: company?.name ?? '' });
                            }}
                            className={inputClass(form.errors.company_id)}
                        >
                            <option value="">{companies ? 'Pilih perusahaan' : 'Memuat perusahaan...'}</option>
                            {companies?.map((company) => (
                                <option key={company.id} value={company.id}>
                                    {company.name}
                                </option>
                            ))}
                        </select>
                    </FormField>

                    <FormField id="scheduled_date" label="Tanggal kedatangan" error={form.errors.scheduled_date}>
                        <input id="scheduled_date" type="date" value={form.data.scheduled_date} onChange={(event) => form.setData('scheduled_date', event.target.value)} className={inputClass(form.errors.scheduled_date)} />
                    </FormField>

                    <FormField id="mcu_type" label="Jenis MCU" error={form.errors.mcu_type}>
                        <select id="mcu_type" value={form.data.mcu_type} onChange={(event) => form.setData('mcu_type', event.target.value)} className={inputClass(form.errors.mcu_type)}>
                            {mcuTypes.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </select>
                    </FormField>

                    <FormField id="pic" label="PIC perusahaan (opsional)" error={form.errors.pic}>
                        <input id="pic" value={form.data.pic} onChange={(event) => form.setData('pic', event.target.value)} placeholder="Nama & no. HP PIC" className={inputClass(form.errors.pic)} />
                    </FormField>

                    <div className="md:col-span-2">
                        <FormField id="file" label="File peserta (CSV)" error={form.errors.file}>
                            <label className="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed border-line bg-surface px-4 py-6 text-center text-sm text-slate-500 hover:border-primary">
                                <Upload size={22} className="text-primary" />
                                {form.data.file ? <b className="text-navy">{form.data.file.name}</b> : <b className="text-navy">Klik untuk memilih file</b>}
                                Kolom wajib: NIK, Nama, Jabatan, Area kerja. Dari Excel: Simpan sebagai → CSV.
                                <input id="file" type="file" accept=".csv,text/csv" className="hidden" onChange={(event) => form.setData('file', event.target.files?.[0] ?? null)} />
                            </label>
                        </FormField>
                    </div>
                </div>

                <div className="mt-5 flex gap-3">
                    <button type="submit" disabled={form.processing} className={buttonClass.primary}>
                        {form.processing ? <LoaderCircle size={16} className="animate-spin" /> : <Upload size={16} />}
                        Unggah & periksa
                    </button>
                    <button type="button" onClick={onClose} className={buttonClass.secondary}>
                        Batal
                    </button>
                </div>
            </Panel>
        </form>
    );
}
