
"use client";

import Link from "next/link";
import { Suspense } from "react";
import { useSearchParams } from "next/navigation";
import PatientHeader from "@/components/PatientHeader";

const paragraphs = [
  "Pemeriksaan HIV merupakan pemeriksaan untuk mengetahui ada atau tidaknya infeksi Human Immunodeficiency Virus (HIV) dalam tubuh seseorang.",

  "Pemeriksaan dilakukan sesuai dengan prosedur dan ketentuan pelayanan kesehatan yang berlaku. Petugas kesehatan akan memberikan penjelasan mengenai pemeriksaan sebelum tindakan dilakukan.",

  "Hasil pemeriksaan merupakan informasi kesehatan pribadi yang bersifat rahasia dan harus dijaga kerahasiaannya sesuai dengan ketentuan peraturan perundang-undangan.",

  "Apabila terdapat hasil pemeriksaan yang memerlukan tindak lanjut, petugas kesehatan akan memberikan informasi dan arahan sesuai prosedur pelayanan kesehatan.",
];

function HivConsentContent() {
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

          <header className="mb-8">
            <p className="text-sm font-semibold tracking-wide text-[#163B68]">
              DOKUMEN PERSETUJUAN 2
            </p>

            <h1 className="mt-2 text-2xl font-bold text-slate-900 sm:text-3xl">
              Persetujuan Pemeriksaan HIV
            </h1>

            <p className="mt-3 text-sm leading-6 text-slate-600">
              Silakan baca informasi mengenai pemeriksaan HIV berikut
              sebelum menentukan pilihan persetujuan.
            </p>
          </header>

          <article className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
            <h2 className="mb-6 border-b border-slate-200 pb-5 text-center text-base font-bold uppercase tracking-wide text-slate-900">
              Pemeriksaan HIV
            </h2>

            <div className="space-y-5 text-justify text-sm leading-7 text-slate-700">
              {paragraphs.map((paragraph, index) => (
                <p key={index}>{paragraph}</p>
              ))}
            </div>

            <div className="mt-8 rounded-xl bg-blue-50 p-4">
              <p className="text-sm leading-6 text-[#163B68]">
                Jika Anda memiliki pertanyaan mengenai pemeriksaan HIV,
                silakan tanyakan kepada petugas kesehatan sebelum
                memberikan persetujuan.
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

export default function HivConsentPage() {
  return (
    <Suspense
      fallback={
        <main className="min-h-screen bg-slate-50">
          <PatientHeader />
        </main>
      }
    >
      <HivConsentContent />
    </Suspense>
  );
}
