import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import type { CategoryOption, Examination } from '@/types/api';

type ExaminationFormProps = {
    examination: Examination | null;
    categories: CategoryOption[];
};

/** Tambah (POST) / ubah (PATCH) item pemeriksaan. */
export default function ExaminationForm({ examination, categories }: ExaminationFormProps) {
    const isEdit = examination !== null;

    const form = useForm({
        categoryId: String(examination?.category?.id ?? examination?.categoryId ?? ''),
        code: examination?.code ?? '',
        name: examination?.name ?? '',
        unit: examination?.unit ?? '',
        referenceRange: examination?.referenceRange ?? '',
        basePrice: String(examination?.basePrice ?? 0),
        description: examination?.description ?? '',
        sortOrder: String(examination?.sortOrder ?? ''),
        status: examination?.status ?? 'ACTIVE',
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (isEdit) {
            form.patch(`/cms/examinations/${examination.id}`);
        } else {
            form.post('/cms/examinations');
        }
    }

    const text = (name: keyof typeof form.data, label: string, type = 'text') => (
        <FormField id={name} label={label} error={form.errors[name]}>
            <input
                id={name}
                type={type}
                value={form.data[name]}
                onChange={(event) => form.setData(name, event.target.value)}
                className={inputClass(form.errors[name])}
            />
        </FormField>
    );

    return (
        <CmsLayout title={isEdit ? `Ubah ${examination.name}` : 'Tambah Item Pemeriksaan'}>
            <form onSubmit={handleSubmit}>
                <Panel className="max-w-3xl space-y-5">
                    <FormField id="categoryId" label="Kategori" error={form.errors.categoryId}>
                        <select
                            id="categoryId"
                            value={form.data.categoryId}
                            onChange={(event) => form.setData('categoryId', event.target.value)}
                            className={inputClass(form.errors.categoryId)}
                        >
                            <option value="">Pilih kategori</option>
                            {categories.map((category) => (
                                <option key={category.id} value={category.id}>
                                    {category.unitName} — {category.name}
                                </option>
                            ))}
                        </select>
                    </FormField>

                    <div className="grid gap-5 sm:grid-cols-2">
                        {text('code', 'Kode')}
                        {text('name', 'Nama Pemeriksaan')}
                        {text('unit', 'Satuan (opsional)')}
                        {text('referenceRange', 'Nilai Rujukan (opsional)')}
                        {text('basePrice', 'Harga Dasar', 'number')}
                        {text('sortOrder', 'Urutan Tampil', 'number')}
                    </div>

                    <FormField id="description" label="Deskripsi (opsional)" error={form.errors.description}>
                        <textarea
                            id="description"
                            rows={3}
                            value={form.data.description}
                            onChange={(event) => form.setData('description', event.target.value)}
                            className={inputClass(form.errors.description)}
                        />
                    </FormField>

                    <FormField id="status" label="Status" error={form.errors.status}>
                        <select
                            id="status"
                            value={form.data.status}
                            onChange={(event) => form.setData('status', event.target.value as typeof form.data.status)}
                            className={inputClass(form.errors.status)}
                        >
                            <option value="ACTIVE">Aktif</option>
                            <option value="INACTIVE">Nonaktif</option>
                        </select>
                    </FormField>

                    <div className="flex gap-3 border-t border-line pt-5">
                        <button type="submit" disabled={form.processing} className={buttonClass.primary}>
                            {form.processing ? 'Menyimpan...' : 'Simpan'}
                        </button>
                        <Link href="/cms/examinations" className={buttonClass.secondary}>
                            Batal
                        </Link>
                    </div>
                </Panel>
            </form>
        </CmsLayout>
    );
}
