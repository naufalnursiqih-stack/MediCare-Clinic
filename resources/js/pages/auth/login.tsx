import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Eye, EyeOff, IdCard, LoaderCircle, LockKeyhole } from 'lucide-react';
import { useState, type FormEvent } from 'react';

const fieldWrapperClass =
    'flex h-[55px] items-center gap-3 rounded-xl border border-[#DCE5F0] px-4 transition focus-within:border-[#2B80BD] focus-within:ring-2 focus-within:ring-[#2B80BD]/10';

const fieldInputClass =
    'h-full w-full bg-transparent text-sm text-[#34445F] outline-none placeholder:text-[#91A5C1]';

export default function Login() {
    const { flash } = usePage();
    const form = useForm({ identifier: '', password: '' });
    const [isPasswordVisible, setIsPasswordVisible] = useState(false);

    /** POST /login: NIK / No. HP dicocokkan ke email akun, lalu backend `POST /api/v1/auth/patient/login`. */
    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/login', { onFinish: () => form.reset('password') });
    }

    // Pesan dari server: gagal login (flash error) atau error validasi field.
    const message = flash.error ?? form.errors.identifier ?? form.errors.password;

    const PasswordIcon = isPasswordVisible ? EyeOff : Eye;

    return (
        <main className="flex min-h-screen items-center justify-center bg-surface px-5 py-10">
            <Head title="Masuk" />

            <div className="grid min-h-[630px] w-full max-w-[1216px] grid-cols-1 overflow-hidden rounded-[28px] bg-white shadow-[0_18px_35px_rgba(15,45,80,0.12)] lg:grid-cols-2">
                {/* Panel kiri: sambutan */}
                <section className="relative flex flex-col justify-between overflow-hidden bg-gradient-to-br from-[#173F73] via-[#194A7D] to-[#123768] px-8 py-10 text-white sm:px-12 sm:py-12 lg:px-10 lg:py-[52px] xl:px-[54px]">
                    <div>
                        <div className="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-4 py-2">
                            <span className="h-2 w-2 rounded-full bg-[#35C2B5]" />
                            <span className="text-xs font-semibold tracking-wide text-[#83D8D4]">
                                MEIDAC PATIENT PORTAL
                            </span>
                        </div>

                        <h1 className="mt-7 text-3xl leading-[1.35] font-bold sm:text-4xl">
                            Selamat Datang
                            <br />
                            <span className="text-[#75D5D0]">Kembali</span>
                        </h1>

                        <p className="mt-7 max-w-[390px] text-[15px] leading-8 text-blue-100">
                            Masuk ke akun Anda untuk mengakses layanan administrasi dan informasi pendaftaran pasien
                            Klinik Klinika Medika Utama.
                        </p>

                        <div className="mt-10 h-1 w-16 rounded-full bg-[#35C2B5]" />
                    </div>

                    <p className="mt-12 text-xs text-blue-200">© 2026 MEIDAC Patient Portal</p>
                </section>

                {/* Panel kanan: formulir */}
                <section className="flex items-center justify-center bg-white px-8 py-12 sm:px-12 lg:px-10 xl:px-[64px]">
                    <div className="w-full max-w-[440px]">
                        <div className="mb-8">
                            <p className="text-xs font-bold tracking-[0.2em] text-[#27AAA9]">PATIENT ACCOUNT</p>
                            <h2 className="mt-3 text-3xl font-bold tracking-tight text-[#173F73]">Masuk ke Akun</h2>
                            <p className="mt-3 text-sm leading-7 text-[#687F9F]">
                                Masuk dengan NIK atau No. HP dan password yang telah Anda daftarkan.
                            </p>
                        </div>

                        <form onSubmit={handleSubmit} className="space-y-6">
                            <div>
                                <label htmlFor="identifier" className="mb-2 block text-sm font-semibold text-[#34445F]">
                                    NIK atau No. HP
                                </label>
                                <div className={fieldWrapperClass}>
                                    <IdCard className="h-5 w-5 shrink-0 text-muted-icon" />
                                    <input
                                        id="identifier"
                                        type="text"
                                        inputMode="numeric"
                                        autoComplete="username"
                                        required
                                        value={form.data.identifier}
                                        onChange={(event) => form.setData('identifier', event.target.value)}
                                        placeholder="16 angka NIK atau 08xxxxxxxxxx"
                                        className={fieldInputClass}
                                    />
                                </div>
                            </div>

                            <div>
                                <label htmlFor="password" className="mb-2 block text-sm font-semibold text-[#34445F]">
                                    Password
                                </label>
                                <div className={fieldWrapperClass}>
                                    <LockKeyhole className="h-5 w-5 shrink-0 text-muted-icon" />
                                    <input
                                        id="password"
                                        type={isPasswordVisible ? 'text' : 'password'}
                                        autoComplete="current-password"
                                        required
                                        value={form.data.password}
                                        onChange={(event) => form.setData('password', event.target.value)}
                                        placeholder="Masukkan password"
                                        className={fieldInputClass}
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setIsPasswordVisible((visible) => !visible)}
                                        aria-label={isPasswordVisible ? 'Sembunyikan password' : 'Tampilkan password'}
                                        className="shrink-0 text-muted-icon transition hover:text-[#287DB8]"
                                    >
                                        <PasswordIcon className="h-5 w-5" />
                                    </button>
                                </div>
                            </div>

                            {message && (
                                <div
                                    role="alert"
                                    className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm leading-6 text-red-700"
                                >
                                    {message}
                                </div>
                            )}

                            {!message && flash.success && (
                                <div className="rounded-lg border border-[#DCE9F5] bg-surface px-4 py-3 text-sm leading-6 text-[#45617F]">
                                    {flash.success}
                                </div>
                            )}

                            <button
                                type="submit"
                                disabled={form.processing}
                                className="flex h-[55px] w-full items-center justify-center gap-2 rounded-xl bg-[#287DBB] text-sm font-semibold text-white shadow-[0_4px_8px_rgba(40,125,187,0.2)] transition hover:bg-[#216DA6] active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                {form.processing && <LoaderCircle size={18} className="animate-spin" />}
                                {form.processing ? 'Memproses...' : 'Masuk'}
                            </button>
                        </form>

                        <div className="mt-9 border-t border-[#EEF2F7] pt-7 text-center">
                            <p className="text-sm text-[#687F9F]">
                                Belum memiliki akun?{' '}
                                <Link href="/register" className="font-semibold text-[#287DBB] hover:text-[#175B91]">
                                    Daftar Pasien
                                </Link>
                            </p>

                            <p className="mt-2 text-sm text-[#687F9F]">
                                Petugas klinik?{' '}
                                <Link href="/cms/login" className="font-semibold text-[#287DBB] hover:text-[#175B91]">
                                    Masuk ke CMS
                                </Link>
                            </p>

                            <Link
                                href="/"
                                className="mt-7 inline-flex items-center gap-2 text-xs text-[#91A5C1] transition hover:text-[#287DBB]"
                            >
                                <ArrowLeft className="h-3.5 w-3.5" />
                                Kembali ke halaman utama
                            </Link>
                        </div>
                    </div>
                </section>
            </div>
        </main>
    );
}
