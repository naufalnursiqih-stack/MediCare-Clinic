import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import CodeField, { isCodeUsed } from '@/components/cms/code-field';
import { Panel } from '@/components/cms/ui';
import FormField from '@/components/form/form-field';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import type { Company } from '@/types/api';

type CompanyFormProps = {
    company: Company | null;
    /** Kode otomatis untuk perusahaan baru (melanjutkan pola kode yang ada). */
    suggestedCode: string | null;
    /** Kode yang sudah dipakai perusahaan lain. */
    usedCodes: string[];
};

type TextFieldName =
    | 'name'
    | 'phone'
    | 'contactEmail'
    | 'picName'
    | 'picPhone'
    | 'contractNumber'
    | 'cooperationStartDate'
    | 'cooperationEndDate';

/** Tambah (POST) / ubah (PATCH) perusahaan. */
export default function CompanyForm({ company, suggestedCode, usedCodes }: CompanyFormProps) {
    const isEdit = company !== null;

    const form = useForm({
        code: company?.code ?? suggestedCode ?? '',
        name: company?.name ?? '',
        address: company?.address ?? '',
        phone: company?.phone ?? '',
        contactEmail: company?.contactEmail ?? '',
        picName: company?.picName ?? '',
        picPhone: company?.picPhone ?? '',
        cooperationType: company?.cooperationType ?? 'MOU',
        contractNumber: company?.contractNumber ?? '',
        cooperationStartDate: company?.cooperationStartDate?.slice(0, 10) ?? '',
        cooperationEndDate: company?.cooperationEndDate?.slice(0, 10) ?? '',
        cooperationNotes: company?.cooperationNotes ?? '',
        status: company?.status ?? 'ACTIVE',
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (isEdit) {
            form.patch(`/cms/companies/${company.id}`);
        } else {
            form.post('/cms/companies');
        }
    }

    const text = (name: TextFieldName, label: string, type = 'text') => (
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
        <CmsLayout title={isEdit ? `Ubah ${company.name}` : 'Tambah Perusahaan'}>
            <form onSubmit={handleSubmit} className="max-w-4xl space-y-6">
                <Panel title="Profil Perusahaan" className="space-y-5">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <CodeField
                            label="Kode Perusahaan"
                            value={form.data.code}
                            onChange={(value) => form.setData('code', value)}
                            error={form.errors.code}
                            suggestedCode={suggestedCode}
                            usedCodes={usedCodes}
                        />
                        {text('name', 'Nama Perusahaan')}
                        {text('phone', 'Telepon')}
                        {text('contactEmail', 'Email Kontak', 'email')}
                        {text('picName', 'Nama PIC (opsional)')}
                        {text('picPhone', 'Telepon PIC (opsional)')}
                    </div>

                    <FormField id="address" label="Alamat" error={form.errors.address}>
                        <textarea
                            id="address"
                            rows={2}
                            value={form.data.address}
                            onChange={(event) => form.setData('address', event.target.value)}
                            className={inputClass(form.errors.address)}
                        />
                    </FormField>
                </Panel>

                <Panel title="Kerja Sama" className="space-y-5">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <FormField id="cooperationType" label="Jenis Kerja Sama" error={form.errors.cooperationType}>
                            <select
                                id="cooperationType"
                                value={form.data.cooperationType}
                                onChange={(event) => form.setData('cooperationType', event.target.value as typeof form.data.cooperationType)}
                                className={inputClass(form.errors.cooperationType)}
                            >
                                <option value="MOU">MOU</option>
                                <option value="NON_MOU">Non-MOU</option>
                            </select>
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
                                <option value="EXPIRED">Kedaluwarsa</option>
                            </select>
                        </FormField>

                        {text('contractNumber', 'Nomor Kontrak (opsional)')}
                        <div />
                        {text('cooperationStartDate', 'Mulai Kerja Sama', 'date')}
                        {text('cooperationEndDate', 'Akhir Kerja Sama', 'date')}
                    </div>

                    <FormField id="cooperationNotes" label="Catatan (opsional)" error={form.errors.cooperationNotes}>
                        <textarea
                            id="cooperationNotes"
                            rows={2}
                            value={form.data.cooperationNotes}
                            onChange={(event) => form.setData('cooperationNotes', event.target.value)}
                            className={inputClass(form.errors.cooperationNotes)}
                        />
                    </FormField>
                </Panel>

                <div className="flex gap-3">
                    <button type="submit" disabled={form.processing || isCodeUsed(form.data.code, usedCodes)} className={buttonClass.primary}>
                        {form.processing ? 'Menyimpan...' : 'Simpan'}
                    </button>
                    <Link href={isEdit ? `/cms/companies/${company.id}` : '/cms/companies'} className={buttonClass.secondary}>
                        Batal
                    </Link>
                </div>
            </form>
        </CmsLayout>
    );
}
