import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, Save, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';

import { Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { cn, formatDateTime } from '@/lib/utils';

import type { ConsentTemplateRow } from './index';

type ConsentTemplateFormProps = {
    template: ConsentTemplateRow | null;
    versions?: { version: number; createdAt: string; createdBy: string | null }[];
    companies: { id: number; name: string }[];
};

/** Tambah dokumen persetujuan, atau simpan perubahan sebagai versi baru. */
export default function ConsentTemplateForm({ template, versions = [], companies }: ConsentTemplateFormProps) {
    const isEdit = template !== null;
    const content = template?.content;

    const form = useForm({
        key: template?.key ?? '',
        purposes: template?.purposes ?? (['MCU'] as ('MCU' | 'GENERAL')[]),
        company_ids: template?.companyIds ?? ([] as number[]),
        is_required: template?.isRequired ?? true,
        frequency: template?.frequency ?? 'EVERY_VISIT',
        sort_order: String(template?.sortOrder ?? 0),
        content: {
            label: content?.label ?? 'DOKUMEN PERSETUJUAN',
            shortTitle: content?.shortTitle ?? '',
            pageTitle: content?.pageTitle ?? '',
            documentTitle: content?.documentTitle ?? '',
            letterTitle: content?.letterTitle ?? '',
            summary: content?.summary ?? '',
            intro: content?.intro ?? '',
            preamble: content?.preamble ?? '',
            clauses: content?.clauses?.length ? content.clauses : [''],
            numbered: content?.numbered ?? true,
            closing: content?.closing ?? '',
            note: content?.note ?? '',
        },
    });
    const errors = form.errors as Record<string, string | undefined>;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (isEdit) {
            form.put(`/cms/consent/${template.key}`);
        } else {
            form.post('/cms/consent');
        }
    }

    function setContent<K extends keyof typeof form.data.content>(field: K, value: (typeof form.data.content)[K]) {
        form.setData('content', { ...form.data.content, [field]: value });
    }

    function toggle<T>(list: T[], value: T): T[] {
        return list.includes(value) ? list.filter((item) => item !== value) : [...list, value];
    }

    const text = (field: 'shortTitle' | 'pageTitle' | 'documentTitle' | 'letterTitle' | 'summary' | 'intro' | 'label', label: string) => (
        <FormField id={`content-${field}`} label={label} error={errors[`content.${field}`]}>
            <input id={`content-${field}`} value={form.data.content[field]} onChange={(event) => setContent(field, event.target.value)} className={inputClass(errors[`content.${field}`])} />
        </FormField>
    );

    const area = (field: 'preamble' | 'closing' | 'note', label: string) => (
        <FormField id={`content-${field}`} label={label} error={errors[`content.${field}`]}>
            <textarea id={`content-${field}`} rows={3} value={form.data.content[field]} onChange={(event) => setContent(field, event.target.value)} className={inputClass(errors[`content.${field}`])} />
        </FormField>
    );

    return (
        <CmsLayout
            title={isEdit ? `Ubah ${content?.shortTitle} (versi ${template.version})` : 'Tambah Dokumen Persetujuan'}
            description={isEdit ? 'Menyimpan perubahan membuat versi baru. Persetujuan yang sudah ditandatangani tetap merujuk versi lama.' : undefined}
            actions={
                <Link href="/cms/consent" className={buttonClass.secondary}>
                    <ArrowLeft size={16} />
                    Master Consent
                </Link>
            }
        >
            <form onSubmit={submit} className="grid gap-4 sm:gap-6 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
                <div className="space-y-6">
                    <Panel title="Isi dokumen" className="space-y-5">
                        {text('shortTitle', 'Judul singkat (daftar persetujuan)')}
                        {text('pageTitle', 'Judul halaman')}
                        {text('documentTitle', 'Judul di dalam dokumen')}
                        {text('letterTitle', 'Judul surat (opsional)')}
                        {text('summary', 'Ringkasan')}
                        {text('intro', 'Kalimat pengantar (opsional)')}
                        {area('preamble', 'Paragraf pembuka (opsional)')}

                        <div>
                            <p className="mb-2 text-sm font-semibold text-navy">Butir pernyataan</p>
                            <div className="space-y-3">
                                {form.data.content.clauses.map((clause, index) => (
                                    <div key={index} className="flex gap-2">
                                        <span className="mt-2 w-6 shrink-0 text-right text-xs text-slate-400">{index + 1}.</span>
                                        <textarea
                                            rows={3}
                                            value={clause}
                                            onChange={(event) => setContent('clauses', form.data.content.clauses.map((item, position) => (position === index ? event.target.value : item)))}
                                            className={inputClass(errors[`content.clauses.${index}`])}
                                        />
                                        <button
                                            type="button"
                                            aria-label="Hapus butir"
                                            disabled={form.data.content.clauses.length === 1}
                                            onClick={() => setContent('clauses', form.data.content.clauses.filter((_, position) => position !== index))}
                                            className="h-9 rounded-lg p-2 text-slate-400 hover:text-red-600 disabled:opacity-30"
                                        >
                                            <Trash2 size={16} />
                                        </button>
                                    </div>
                                ))}
                            </div>
                            {errors['content.clauses'] && <p className="mt-1 text-xs font-semibold text-red-600">{errors['content.clauses']}</p>}
                            <button type="button" onClick={() => setContent('clauses', [...form.data.content.clauses, ''])} className={cn(buttonClass.secondary, 'mt-3')}>
                                <Plus size={16} />
                                Tambah butir
                            </button>
                            <label className="mt-3 flex items-center gap-2 text-sm text-slate-600">
                                <input type="checkbox" checked={form.data.content.numbered} onChange={(event) => setContent('numbered', event.target.checked)} />
                                Tampilkan sebagai daftar bernomor
                            </label>
                        </div>

                        {area('closing', 'Paragraf penutup (opsional)')}
                        {area('note', 'Catatan di akhir dokumen (opsional)')}
                    </Panel>
                </div>

                <aside className="space-y-6 xl:sticky xl:top-6 xl:self-start">
                    <Panel title="Pengaturan" className="space-y-5">
                        {!isEdit && (
                            <FormField id="key" label="Kode dokumen" error={errors.key}>
                                <input id="key" value={form.data.key} onChange={(event) => form.setData('key', event.target.value.toLowerCase())} placeholder="contoh: vale-pernyataan" className={inputClass(errors.key)} />
                                <p className="text-xs text-slate-500">Huruf kecil, angka, dan tanda hubung. Tidak bisa diubah setelah disimpan.</p>
                            </FormField>
                        )}

                        <FormField id="purposes" label="Berlaku untuk" error={errors.purposes}>
                            <div className="flex flex-wrap gap-4 text-sm">
                                {(['MCU', 'GENERAL'] as const).map((purpose) => (
                                    <label key={purpose} className="flex items-center gap-2">
                                        <input type="checkbox" checked={form.data.purposes.includes(purpose)} onChange={() => form.setData('purposes', toggle(form.data.purposes, purpose))} />
                                        {purpose === 'MCU' ? 'MCU' : 'Pelayanan Umum'}
                                    </label>
                                ))}
                            </div>
                        </FormField>

                        <FormField id="frequency" label="Frekuensi tanda tangan" error={errors.frequency}>
                            <select id="frequency" value={form.data.frequency} onChange={(event) => form.setData('frequency', event.target.value as 'EVERY_VISIT' | 'YEARLY')} className={inputClass(errors.frequency)}>
                                <option value="EVERY_VISIT">Setiap kunjungan</option>
                                <option value="YEARLY">Sekali setahun (atau sampai versi berubah)</option>
                            </select>
                        </FormField>

                        <FormField id="company_ids" label="Khusus perusahaan (kosongkan = semua)" error={errors.company_ids}>
                            <div className="max-h-56 space-y-1.5 overflow-y-auto rounded-lg border border-line p-3 text-sm">
                                {companies.length === 0 && <p className="text-xs text-slate-500">Daftar perusahaan belum bisa dimuat.</p>}
                                {companies.map((company) => (
                                    <label key={company.id} className="flex items-center gap-2">
                                        <input type="checkbox" checked={form.data.company_ids.includes(company.id)} onChange={() => form.setData('company_ids', toggle(form.data.company_ids, company.id))} />
                                        {company.name}
                                    </label>
                                ))}
                            </div>
                            <p className="text-xs text-slate-500">Contoh: surat pernyataan owner, dicentang untuk owner beserta kontraktornya.</p>
                        </FormField>

                        <FormField id="sort_order" label="Urutan tampil" error={errors.sort_order}>
                            <input id="sort_order" type="number" min={0} value={form.data.sort_order} onChange={(event) => form.setData('sort_order', event.target.value)} className={inputClass(errors.sort_order)} />
                        </FormField>

                        <button type="submit" disabled={form.processing} className={cn(buttonClass.primary, 'w-full')}>
                            <Save size={16} />
                            {isEdit ? `Simpan sebagai versi ${template.version + 1}` : 'Simpan dokumen'}
                        </button>
                    </Panel>

                    {versions.length > 0 && (
                        <Panel title="Riwayat versi">
                            <ul className="space-y-2 text-sm">
                                {versions.map((version) => (
                                    <li key={version.version} className="flex justify-between gap-3">
                                        <span className="font-semibold text-navy">Versi {version.version}</span>
                                        <span className="text-right text-xs text-slate-500">
                                            {formatDateTime(version.createdAt)}
                                            {version.createdBy ? ` · ${version.createdBy}` : ''}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                </aside>
            </form>
        </CmsLayout>
    );
}
