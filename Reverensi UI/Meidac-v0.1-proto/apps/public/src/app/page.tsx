
import Link from "next/link";
import {
  ArrowRight,
  CheckCircle2,
  ClipboardCheck,
  HeartPulse,
  Hospital,
} from "lucide-react";

import PatientHeader from "@/components/PatientHeader"

export default function HomePage() {
  return (
    <>
      <PatientHeader />

      <main>
        <section className="relative overflow-hidden bg-[#F4F8FC]">
          <div className="absolute -right-32 -top-32 h-96 w-96 rounded-full bg-[#2878B9]/10 blur-3xl" />
          <div className="absolute -bottom-40 -left-20 h-80 w-80 rounded-full bg-[#36B7B0]/10 blur-3xl" />

          <div className="relative mx-auto grid max-w-7xl items-center gap-10 px-5 py-12 sm:py-16 lg:grid-cols-2 lg:gap-12 lg:px-8 lg:py-24">
            {/* Sambutan */}
            <div>
              <div className="inline-flex items-center gap-2 rounded-full border border-[#DCE8F3] bg-white px-4 py-2">
                <span className="h-2 w-2 rounded-full bg-[#36B7B0]" />
                <span className="text-xs font-semibold text-[#2878B9]">
                  Klinik Sagraha Husada
                </span>
              </div>

              <h2 className="mt-7 text-3xl font-bold leading-tight tracking-tight text-[#123B70] sm:text-4xl lg:text-5xl">
                Selamat Datang
                <span className="mt-2 block text-[#2878B9]">
                  di Portal Pasien MEIDAC
                </span>
              </h2>

              <p className="mt-6 max-w-lg text-sm leading-7 text-slate-600 sm:text-base">
                Portal ini merupakan sarana digital untuk
                mengakses layanan administrasi dan pendaftaran
                pasien Klinik Sagraha Husada.
              </p>

              <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                <Link
                  href="/register"
                  className="inline-flex items-center justify-center gap-2 rounded-xl bg-[#2878B9] px-6 py-3.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#123B70]"
                >
                  Daftar Pasien
                  <ArrowRight size={18} />
                </Link>

                <Link
                  href="/login"
                  className="inline-flex items-center justify-center rounded-xl border border-[#C9D9E8] bg-white px-6 py-3.5 text-sm font-semibold text-[#123B70] transition hover:border-[#2878B9] hover:text-[#2878B9]"
                >
                  Masuk
                </Link>
              </div>

              <div className="mt-6 flex items-center gap-2 text-xs text-slate-500">
                <CheckCircle2 size={16} className="text-[#36B7B0]" />
                Portal resmi Klinik Sagraha Husada.
              </div>
            </div>

            {/* Informasi Layanan */}
            <div className="relative">
              <div className="rounded-3xl border border-[#E1EAF3] bg-white p-5 shadow-xl shadow-[#123B70]/5 sm:p-8">
                <div className="flex items-center justify-between gap-3">
                  <div>
                    <p className="text-sm font-medium text-slate-500">
                      Informasi Layanan
                    </p>
                    <h3 className="mt-1 text-xl font-bold text-[#123B70]">
                      Jenis Layanan
                    </h3>
                  </div>

                  <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#EAF3FA] text-[#2878B9]">
                    <HeartPulse size={27} />
                  </div>
                </div>

                {/* Kartu Layanan */}
                <div className="mt-6 grid gap-4 sm:grid-cols-2">
                  <Link
                    href="/mcu"
                    className="block rounded-2xl border border-[#E1EAF3] p-5 transition hover:border-[#2878B9] hover:shadow-md"
                  >
                    <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-[#EAF3FA] text-[#2878B9]">
                      <ClipboardCheck size={23} />
                    </div>

                    <h4 className="mt-4 font-semibold text-[#123B70]">
                      Medical Check Up
                    </h4>

                    <p className="mt-2 text-xs leading-6 text-slate-500">
                      Pemeriksaan kesehatan untuk kebutuhan
                      individu maupun perusahaan.
                    </p>
                  </Link>

                  <Link
                    href="/layanan-umum"
                    className="block rounded-2xl border border-[#E1EAF3] p-5 transition hover:border-[#2878B9] hover:shadow-md"
                  >
                    <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-[#E5F7F5] text-[#249C98]">
                      <Hospital size={23} />
                    </div>

                    <h4 className="mt-4 font-semibold text-[#123B70]">
                      Layanan Umum
                    </h4>

                    <p className="mt-2 text-xs leading-6 text-slate-500">
                      Konsultasi dan pemeriksaan kesehatan umum.
                    </p>
                  </Link>
                </div>

                {/* Informasi Pendaftaran */}
                <div className="mt-5 flex items-start gap-3 rounded-xl bg-[#EAF3FA] p-4">
                  <CheckCircle2
                    size={20}
                    className="mt-0.5 shrink-0 text-[#249C98]"
                  />

                  <div>
                    <p className="text-sm font-semibold text-[#123B70]">
                      Informasi Pendaftaran
                    </p>
                    <p className="mt-1 text-xs leading-5 text-slate-600">
                      Pasien dapat mengisi informasi awal dan
                      melengkapi persetujuan sebelum proses
                      registrasi di klinik.
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>
      </main>
    </>
  );
}
