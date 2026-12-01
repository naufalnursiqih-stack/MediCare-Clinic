
"use client";

import { Suspense } from "react";
import { useSearchParams } from "next/navigation";
import PatientHeader from "@/components/PatientHeader";

import {
  Clock3,
  ClipboardCheck,
  MapPin,
  CheckCircle2,
  ArrowRight,
  Ticket,
  Info,
} from "lucide-react";

function QueueContent() {
  const searchParams = useSearchParams();
  const visitId = searchParams.get("visitId");

  return (
    <main className="min-h-screen bg-[#F5F8FC]">
      <PatientHeader />

      <section className="px-5 py-8 sm:px-8 sm:py-12">
        <div className="mx-auto max-w-3xl">

          {/* STATUS PENDAFTARAN */}
          <div className="mb-7 text-center">
            <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-blue-50">
              <CheckCircle2
                size={34}
                className="text-[#245BA8]"
              />
            </div>

            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-[#3675B9]">
              Tahap Pendaftaran
            </p>

            <h1 className="mt-2 text-2xl font-bold tracking-tight text-[#163B68] sm:text-3xl">
              Anda Berada di Halaman Antrian
            </h1>

            <p className="mx-auto mt-3 max-w-lg text-sm leading-6 text-slate-500">
              Silakan menunggu dan ikuti arahan petugas klinik
              untuk melanjutkan proses pendaftaran Anda.
            </p>
          </div>

          {/* QUEUE CARD */}
          <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">

            <div className="bg-[#163B68] px-5 py-5 text-center sm:px-8">
              <div className="mb-2 flex items-center justify-center gap-2 text-blue-100">
                <Ticket size={19} />

                <span className="text-xs font-semibold uppercase tracking-widest">
                  Nomor Antrian
                </span>
              </div>

              <h2 className="text-2xl font-bold text-white sm:text-3xl">
                Menunggu Nomor Antrian
              </h2>

              <p className="mt-2 text-sm text-blue-100">
                Nomor antrian akan ditampilkan setelah kunjungan
                diproses oleh sistem klinik.
              </p>
            </div>

            <div className="p-5 sm:p-8">

              {/* STATUS */}
              <div className="flex items-center justify-center gap-2 rounded-xl border border-blue-100 bg-blue-50 px-4 py-3">
                <span className="relative flex h-2.5 w-2.5">
                  <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue-400 opacity-50" />
                  <span className="relative inline-flex h-2.5 w-2.5 rounded-full bg-[#3675B9]" />
                </span>

                <span className="text-sm font-semibold text-[#163B68]">
                  Menunggu proses registrasi
                </span>
              </div>

              {/* VISIT INFORMATION */}
              <div className="mt-6 rounded-xl border border-slate-200 p-4">
                <p className="text-xs font-medium text-slate-500">
                  ID Kunjungan
                </p>

                <p className="mt-1 break-all text-sm font-bold text-[#163B68]">
                  {visitId || "ID kunjungan belum tersedia"}
                </p>
              </div>

              {/* INSTRUCTIONS */}
              <div className="mt-7">
                <h3 className="text-base font-bold text-[#163B68]">
                  Langkah selanjutnya
                </h3>

                <div className="mt-4 space-y-5">

                  <div className="flex items-start gap-4">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#245BA8]">
                      <MapPin size={20} />
                    </div>

                    <div>
                      <p className="text-sm font-semibold text-slate-800">
                        Menuju meja registrasi
                      </p>

                      <p className="mt-1 text-sm leading-5 text-slate-500">
                        Silakan menuju meja registrasi klinik
                        dan tunjukkan informasi kunjungan Anda
                        kepada petugas.
                      </p>
                    </div>
                  </div>

                  <div className="flex items-start gap-4">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#245BA8]">
                      <ClipboardCheck size={20} />
                    </div>

                    <div>
                      <p className="text-sm font-semibold text-slate-800">
                        Verifikasi data
                      </p>

                      <p className="mt-1 text-sm leading-5 text-slate-500">
                        Petugas akan memeriksa identitas,
                        kelengkapan pendaftaran, dan data
                        pemeriksaan Anda.
                      </p>
                    </div>
                  </div>

                  <div className="flex items-start gap-4">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#245BA8]">
                      <Clock3 size={20} />
                    </div>

                    <div>
                      <p className="text-sm font-semibold text-slate-800">
                        Menunggu arahan petugas
                      </p>

                      <p className="mt-1 text-sm leading-5 text-slate-500">
                        Setelah proses registrasi selesai,
                        petugas akan memberikan informasi
                        mengenai tahapan pemeriksaan berikutnya.
                      </p>
                    </div>
                  </div>

                </div>
              </div>

              {/* INFORMATION */}
              <div className="mt-7 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
                <Info
                  size={19}
                  className="mt-0.5 shrink-0 text-amber-700"
                />

                <p className="text-xs leading-5 text-amber-800">
                  Mohon tetap berada di area klinik dan ikuti
                  arahan petugas. Jangan meninggalkan area
                  pelayanan sebelum mendapatkan informasi
                  lebih lanjut.
                </p>
              </div>

            </div>
          </section>

          {/* FOOTER */}
          <footer className="mt-8 border-t border-slate-200 pt-5 text-center">
            <p className="text-xs text-slate-400">
              MEIDAC Patient Portal
            </p>

            <p className="mt-1 text-xs text-slate-400">
              Klinik Sagraha Husada
            </p>
          </footer>

        </div>
      </section>
    </main>
  );
}

export default function QueuePage() {
  return (
    <Suspense
      fallback={
        <main className="min-h-screen bg-[#F5F8FC]">
          <PatientHeader />

          <div className="px-5 py-10 text-center text-sm text-slate-500">
            Memuat halaman antrian...
          </div>
        </main>
      }
    >
      <QueueContent />
    </Suspense>
  );
}
