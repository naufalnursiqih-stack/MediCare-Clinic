import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle, LockKeyhole, Mail } from 'lucide-react';
import type { FormEvent } from 'react';

import FormField from '@/components/form/form-field';
import IconInput from '@/components/form/icon-input';
import { inputClass } from '@/components/form/input-styles';
import PasswordInput from '@/components/form/password-input';

/** Login petugas klinik (POST /api/v1/auth/cms/login). */
export default function CmsLogin() {
    const { flash } = usePage();
    const form = useForm({ email: '', password: '' });

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/cms/login', { onFinish: () => form.reset('password') });
    }

    const errorMessage = flash.error;

    return (
        <main className="flex min-h-screen items-center justify-center bg-gradient-to-br from-[#173F73] via-[#194A7D] to-[#123768] px-5 py-10">
            <Head title="Login CMS" />

            <div className="w-full max-w-md rounded-[28px] bg-white p-8 shadow-[0_18px_35px_rgba(15,45,80,0.25)] sm:p-10">
                <img src="/images/meidac-logo.png" alt="MEIDAC" className="h-16 w-auto object-contain" />

                <p className="mt-6 text-xs font-bold tracking-[0.2em] text-[#27AAA9]">CMS PETUGAS KLINIK</p>
                <h1 className="mt-2 text-2xl font-bold text-navy">Masuk ke CMS</h1>
                <p className="mt-2 text-sm leading-6 text-slate-500">Gunakan akun petugas yang terdaftar di sistem klinik.</p>

                <form onSubmit={handleSubmit} className="mt-7 space-y-5">
                    <FormField id="email" label="Email" error={form.errors.email}>
                        <IconInput icon={Mail}>
                            <input
                                id="email"
                                type="email"
                                autoComplete="username"
                                required
                                value={form.data.email}
                                onChange={(event) => form.setData('email', event.target.value)}
                                className={inputClass(form.errors.email, 'pl-11')}
                            />
                        </IconInput>
                    </FormField>

                    <FormField id="password" label="Password" error={form.errors.password}>
                        <PasswordInput
                            id="password"
                            autoComplete="current-password"
                            required
                            value={form.data.password}
                            onChange={(event) => form.setData('password', event.target.value)}
                            error={form.errors.password}
                        />
                    </FormField>

                    {errorMessage && (
                        <div role="alert" className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            {errorMessage}
                        </div>
                    )}

                    <button
                        type="submit"
                        disabled={form.processing}
                        className="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-primary text-sm font-semibold text-white transition hover:bg-navy disabled:opacity-60"
                    >
                        {form.processing ? <LoaderCircle size={18} className="animate-spin" /> : <LockKeyhole size={17} />}
                        {form.processing ? 'Memproses...' : 'Masuk'}
                    </button>
                </form>

                <Link href="/" className="mt-7 inline-flex items-center gap-2 text-xs text-slate-400 transition hover:text-primary">
                    <ArrowLeft size={14} />
                    Kembali ke Portal Pasien
                </Link>
            </div>
        </main>
    );
}
