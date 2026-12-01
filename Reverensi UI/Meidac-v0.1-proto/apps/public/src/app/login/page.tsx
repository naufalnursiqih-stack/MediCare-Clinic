
"use client";

import { useState, FormEvent } from "react";
import Link from "next/link";
import {
  ArrowLeft,
  Eye,
  EyeOff,
  LockKeyhole,
  Mail,
} from "lucide-react";

export default function LoginPage() {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [message, setMessage] = useState("");

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    setMessage(
      "Tampilan login sudah siap. Autentikasi akan diaktifkan setelah integrasi server tersedia."
    );
  }

  return (
    <main className="min-h-screen bg-[#F4F8FC] px-5 py-10 flex items-center justify-center">
      <div className="w-full max-w-[1216px] min-h-[630px] overflow-hidden rounded-[28px] bg-white shadow-[0_18px_35px_rgba(15,45,80,0.12)] grid grid-cols-1 lg:grid-cols-2">

        {/* LEFT PANEL */}
        <section className="relative flex flex-col justify-between overflow-hidden bg-gradient-to-br from-[#173F73] via-[#194A7D] to-[#123768] px-8 py-10 sm:px-12 sm:py-12 lg:px-10 xl:px-[54px] lg:py-[52px] text-white">
          <div>
            <div className="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-4 py-2">
              <span className="h-2 w-2 rounded-full bg-[#35C2B5]" />
              <span className="text-xs font-semibold tracking-wide text-[#83D8D4]">
                MEIDAC PATIENT PORTAL
              </span>
            </div>

            <h1 className="mt-7 text-3xl font-bold leading-[1.35] sm:text-4xl">
              Selamat Datang
              <br />
              <span className="text-[#75D5D0]">Kembali</span>
            </h1>

            <p className="mt-7 max-w-[390px] text-[15px] leading-8 text-blue-100">
              Masuk ke akun Anda untuk mengakses layanan administrasi dan
              informasi pendaftaran pasien Klinik Sagraha Husada.
            </p>

            <div className="mt-10 h-1 w-16 rounded-full bg-[#35C2B5]" />
          </div>

          <p className="mt-12 text-xs text-blue-200">
            © 2026 MEIDAC Patient Portal
          </p>
        </section>

        {/* RIGHT PANEL */}
        <section className="flex items-center justify-center bg-white px-8 py-12 sm:px-12 lg:px-10 xl:px-[64px]">
          <div className="w-full max-w-[440px]">
            <div className="mb-8">
              <p className="text-xs font-bold tracking-[0.2em] text-[#27AAA9]">
                PATIENT ACCOUNT
              </p>

              <h2 className="mt-3 text-3xl font-bold tracking-tight text-[#173F73]">
                Masuk ke Akun
              </h2>

              <p className="mt-3 text-sm leading-7 text-[#687F9F]">
                Silakan masukkan email dan password yang telah Anda
                daftarkan.
              </p>
            </div>

            <form onSubmit={handleSubmit} className="space-y-6">
              {/* EMAIL */}
              <div>
                <label
                  htmlFor="email"
                  className="mb-2 block text-sm font-semibold text-[#34445F]"
                >
                  Email
                </label>

                <div className="flex h-[55px] items-center gap-3 rounded-xl border border-[#DCE5F0] px-4 transition focus-within:border-[#2B80BD] focus-within:ring-2 focus-within:ring-[#2B80BD]/10">
                  <Mail className="h-5 w-5 shrink-0 text-[#8CA3C2]" />

                  <input
                    id="email"
                    type="email"
                    autoComplete="email"
                    required
                    value={email}
                    onChange={(event) => setEmail(event.target.value)}
                    placeholder="nama@email.com"
                    className="h-full w-full bg-transparent text-sm text-[#34445F] outline-none placeholder:text-[#91A5C1]"
                  />
                </div>
              </div>

              {/* PASSWORD */}
              <div>
                <label
                  htmlFor="password"
                  className="mb-2 block text-sm font-semibold text-[#34445F]"
                >
                  Password
                </label>

                <div className="flex h-[55px] items-center gap-3 rounded-xl border border-[#DCE5F0] px-4 transition focus-within:border-[#2B80BD] focus-within:ring-2 focus-within:ring-[#2B80BD]/10">
                  <LockKeyhole className="h-5 w-5 shrink-0 text-[#8CA3C2]" />

                  <input
                    id="password"
                    type={showPassword ? "text" : "password"}
                    autoComplete="current-password"
                    required
                    value={password}
                    onChange={(event) => setPassword(event.target.value)}
                    placeholder="Masukkan password"
                    className="h-full w-full bg-transparent text-sm text-[#34445F] outline-none placeholder:text-[#91A5C1]"
                  />

                  <button
                    type="button"
                    onClick={() => setShowPassword(!showPassword)}
                    aria-label={
                      showPassword ? "Sembunyikan password" : "Tampilkan password"
                    }
                    className="shrink-0 text-[#8CA3C2] transition hover:text-[#287DB8]"
                  >
                    {showPassword ? (
                      <EyeOff className="h-5 w-5" />
                    ) : (
                      <Eye className="h-5 w-5" />
                    )}
                  </button>
                </div>
              </div>

              {/* MESSAGE */}
              {message && (
                <div className="rounded-lg border border-[#DCE9F5] bg-[#F4F8FC] px-4 py-3 text-sm leading-6 text-[#45617F]">
                  {message}
                </div>
              )}

              {/* SUBMIT */}
              <button
                type="submit"
                className="flex h-[55px] w-full items-center justify-center rounded-xl bg-[#287DBB] text-sm font-semibold text-white shadow-[0_4px_8px_rgba(40,125,187,0.2)] transition hover:bg-[#216DA6] active:scale-[0.99]"
              >
                Masuk
              </button>
            </form>

            <div className="mt-9 border-t border-[#EEF2F7] pt-7 text-center">
              <p className="text-sm text-[#687F9F]">
                Belum memiliki akun?{" "}
                <Link
                  href="/register"
                  className="font-semibold text-[#287DBB] hover:text-[#175B91]"
                >
                  Daftar Pasien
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
