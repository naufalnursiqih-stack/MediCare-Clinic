
"use client";

import Link from "next/link";
import { Suspense } from "react";
import { useSearchParams } from "next/navigation";
import PatientHeader from "@/components/PatientHeader";

const clauses = [
  "Saya setuju untuk menjalani pemeriksaan kesehatan, baik secara fisik maupun laboratorium, termasuk pemeriksaan Narkoba oleh Klinik Sagraha Husada Medika.",

  "Saya setuju bahwa hasil pemeriksaan Narkoba dapat disampaikan kepada pihak yang berkepentingan sesuai dengan tujuan pemeriksaan dan kebutuhan saya.",
];

function NarcoticsConsentContent() {
  const searchParams = useSearchParams();
  const visitId = searchParams.get("visitId");

  const backUrl = visitId
    ? `/consent?visitId=${encodeURIComponent(visitId)}`
    : "/consent";

  return (
    <>
      <PatientHeader />

      <main className="min-h-screen bg-slate-50 px-4 py-8 sm:px-6 sm:py-12">
        <div className="mx-auto w-full max-w-3xl">
          <Link
            href={backUrl}
            className="mb-8 inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-[#163B68]"
          >
            <span aria-hidden="true">←</span>
            Kembali ke halaman persetujuan
          </Link>

          <header className="mb-8">
            <p className="text-sm font-semibold tracking-wide text-[#163B68]">
              DOKUMEN PERSETUJUAN 4
            </p>

            <h1 className="mt-2 text-2xl font-bold text-slate-900 sm:text-3xl">
              Persetujuan Pemeriksaan Narkoba
            </h1>

            <p className="mt-3 text-sm leading-6 text-slate-600">
              Silakan baca seluruh pernyataan berikut sebelum menentukan
              pilihan persetujuan.
            </p>
          </header>

          <article className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
            <h2 className="mb-6 border-b border-slate-200 pb-5 text-center text-base font-bold uppercase tracking-wide text-slate-900">
              Pernyataan Persetujuan Pemeriksaan Narkoba
            </h2>

            <ol className="list-decimal space-y-6 pl-5 text-justify text-sm leading-7 text-slate-700">
              {clauses.map((clause, index) => (
                <li key={index} className="pl-2">
                  {clause}
                </li>
              ))}
            </ol>

            <div className="mt-8 rounded-xl bg-blue-50 p-4">
              <p className="text-sm leading-6 text-[#163B68]">
                Pastikan Anda telah memahami tujuan pemeriksaan dan
                penyampaian hasil pemeriksaan sebelum memberikan
                persetujuan.
              </p>
            </div>
          </article>

          <div className="mt-6 flex justify-end">
            <Link
              href={backUrl}
              className="inline-flex items-center justify-center rounded-xl bg-[#163B68] px-6 py-3 text-sm font-semibold text-white transition hover:bg-[#102D50]"
            >
              Kembali dan tentukan pilihan
            </Link>
          </div>
        </div>
      </main>
    </>
  );
}

export default function NarcoticsConsentPage() {
  return (
    <Suspense
      fallback={
        <main className="min-h-screen bg-slate-50">
          <PatientHeader />
        </main>
      }
    >
      <NarcoticsConsentContent />
    </Suspense>
  );
}
