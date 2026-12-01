
"use client";

import Link from "next/link";
import { Suspense } from "react";
import { useSearchParams } from "next/navigation";
import PatientHeader from "@/components/PatientHeader";

const clauses = [
  "Bahwa semua informasi dan penjelasan yang saya berikan sehubungan dengan proses pemeriksaan kesehatan atau Medical Check Up (MCU) yang dipersyaratkan oleh Klinik Sagraha Husada Medika adalah benar adanya dan saya bersedia menerima segala konsekuensi yang diberikan oleh Klinik Sagraha Husada Medika apabila ternyata di kemudian hari penjelasan yang saya berikan tersebut tidak benar, baik sebagian maupun seluruhnya.",

  "Menyetujui dan tidak keberatan apabila seluruh hasil dan informasi pemeriksaan kesehatan atau Medical Check Up, termasuk isi dari informasi rekam medis, yang dilakukan terhadap diri saya disampaikan oleh dokter pemeriksa kepada perwakilan yang berwenang di Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja untuk dipergunakan bagi keperluan dan kepentingan Keselamatan dan Kesehatan Kerja di Klinik Sagraha Husada Medika sepenuhnya.",

  "Mengakui dan menerima bahwa MCU yang dipersyaratkan oleh Klinik Sagraha Husada Medika merupakan bagian tidak terpisahkan dari operasional di Klinik Sagraha Husada Medika, sehingga hasil dan kesimpulan akhir dari MCU sepenuhnya menjadi hak dan wewenang Klinik Sagraha Husada Medika.",

  "Untuk selanjutnya dan seterusnya, menyetujui dan tidak keberatan apabila seluruh informasi rekam medis tentang keadaan kesehatan dan penyakit saya untuk diketahui oleh perwakilan yang berwenang di Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja untuk dipergunakan bagi keperluan dan kepentingan sumber daya manusia dan Keselamatan dan Kesehatan Kerja di Klinik Sagraha Husada Medika sepenuhnya.",

  "Membebaskan Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja dan tidak akan pada waktu kapanpun sekarang maupun pada masa depan, mengajukan gugatan ataupun tuntutan baik perdata maupun pidana atau dalam bentuk apapun mengenai hal ini terhadap Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja termasuk para direksi, komisaris, manager, staff, dan para karyawan lainnya termasuk tetapi tidak terbatas pada pengadilan hubungan industrial, pengadilan negeri, pengadilan lainnya, atau dalam persidangan apapun atau lembaga apapun sehubungan dengan hal-hal tersebut di atas.",
];

function McuConsentContent() {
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
              DOKUMEN PERSETUJUAN 1
            </p>

            <h1 className="mt-2 text-2xl font-bold text-slate-900 sm:text-3xl">
              Informed Consent
            </h1>

            <p className="mt-3 text-sm leading-6 text-slate-600">
              Silakan baca seluruh pernyataan berikut dengan saksama
              sebelum menentukan pilihan persetujuan.
            </p>
          </header>

          <article className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
            <div className="mb-7 border-b border-slate-200 pb-5">
              <h2 className="text-center text-base font-bold uppercase tracking-wide text-slate-900">
                Pernyataan Persetujuan Pemeriksaan Kesehatan
              </h2>

              <p className="mt-5 text-justify text-sm leading-7 text-slate-700">
                Untuk memenuhi dan sesuai dengan peraturan perundang-undangan
                khususnya Kepmen 1827.K.30.MEM.2018, jika setiap pekerja wajib
                melakukan pemeriksaan kesehatan, maka dengan ini menyatakan
                hal-hal sebagai berikut:
              </p>
            </div>

            <ol className="list-decimal space-y-6 pl-5 text-justify text-sm leading-7 text-slate-700">
              {clauses.map((clause, index) => (
                <li key={index} className="pl-2">
                  {clause}
                </li>
              ))}
            </ol>

            <p className="mt-8 border-t border-slate-200 pt-6 text-justify text-sm leading-7 text-slate-700">
              Demikian Pernyataan ini saya buat secara sadar, tanpa adanya
              paksaan ataupun tekanan dari pihak manapun.
            </p>

            <div className="mt-8 rounded-xl bg-blue-50 p-4">
              <p className="text-sm leading-6 text-[#163B68]">
                Pastikan Anda telah membaca dan memahami seluruh isi dokumen
                sebelum memilih setuju atau tidak setuju pada halaman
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

export default function McuConsentPage() {
  return (
    <Suspense
      fallback={
        <main className="min-h-screen bg-slate-50">
          <PatientHeader />
        </main>
      }
    >
      <McuConsentContent />
    </Suspense>
  );
}
