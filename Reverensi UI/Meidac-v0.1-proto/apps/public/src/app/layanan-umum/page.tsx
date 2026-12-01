
import Link from "next/link";
import {
  ArrowLeft,
  Stethoscope,
  FlaskConical,
  Microscope,
  ScanLine,
  TestTube,
  FileCheck,
} from "lucide-react";

import PatientHeader from "@/components/PatientHeader";

const serviceCategories = [
  {
    title: "Konsultasi Dokter",
    description:
      "Layanan konsultasi dan pemeriksaan kesehatan oleh tenaga medis sesuai kebutuhan pasien.",
    icon: Stethoscope,
    color: "blue",
    services: [
      "Dokter Umum",
      "Dokter Spesialis Penyakit Dalam",
      "Dokter Spesialis Jantung",
      "Dokter Spesialis THT",
    ],
  },
  {
    title: "Pemeriksaan Laboratorium",
    description:
      "Pemeriksaan sampel darah, urine, dan spesimen lainnya untuk mendukung evaluasi kondisi kesehatan.",
    icon: FlaskConical,
    color: "turquoise",
    services: [
      "Hematologi dan pemeriksaan darah",
      "Pemeriksaan gula darah dan diabetes",
      "Pemeriksaan kolesterol dan lemak darah",
      "Pemeriksaan fungsi hati",
      "Pemeriksaan fungsi ginjal",
      "Pemeriksaan asam urat",
      "Pemeriksaan hormon dan tiroid",
      "Pemeriksaan penanda jantung",
      "Pemeriksaan kehamilan",
    ],
  },
  {
    title: "Pemeriksaan Infeksi dan Penyakit",
    description:
      "Pemeriksaan laboratorium untuk membantu mendeteksi berbagai penyakit infeksi.",
    icon: Microscope,
    color: "blue",
    services: [
      "Pemeriksaan Hepatitis",
      "Pemeriksaan HIV",
      "Pemeriksaan Demam Berdarah Dengue",
      "Pemeriksaan Malaria",
      "Pemeriksaan Tuberkulosis (BTA)",
      "Pemeriksaan Demam Tifoid",
      "Pemeriksaan Sifilis",
    ],
  },
  {
    title: "Pemeriksaan Penunjang",
    description:
      "Pemeriksaan untuk mengevaluasi fungsi organ dan kondisi fisik melalui metode diagnostik.",
    icon: ScanLine,
    color: "turquoise",
    services: [
      "Elektrokardiografi (EKG)",
      "Treadmill Jantung",
      "Audiometri",
      "Spirometri",
      "Rontgen Dada (Chest X-Ray)",
      "Pemeriksaan Visus",
    ],
  },
  {
    title: "Pemeriksaan Narkoba dan Alkohol",
    description:
      "Layanan pemeriksaan untuk mendeteksi keberadaan zat tertentu dalam tubuh.",
    icon: TestTube,
    color: "blue",
    services: [
      "Pemeriksaan Narkoba",
      "Pemeriksaan Alkohol",
    ],
  },
  {
    title: "Pemeriksaan Fisik dan Surat Keterangan",
    description:
      "Pemeriksaan kondisi kesehatan untuk mendukung kebutuhan administrasi dan dokumentasi kesehatan.",
    icon: FileCheck,
    color: "turquoise",
    services: [
      "Pemeriksaan Fisik Umum",
      "Surat Keterangan Berbadan Sehat (SKBS)",
      "Surat Keterangan Bebas Narkoba (SKBN)",
      "Surat Keterangan Sehat (SKS)",
    ],
  },
];

export default function GeneralServicesPage() {
  return (
    <>
      <PatientHeader />

      <main className="min-h-screen bg-[#F4F8FC]">
        <section className="mx-auto max-w-7xl px-5 py-10 sm:py-14 lg:px-8">
          <Link
            href="/"
            className="inline-flex items-center gap-2 text-sm font-medium text-[#2878B9] transition hover:text-[#123B70]"
          >
            <ArrowLeft size={17} />
            Kembali ke Beranda
          </Link>

          <div className="mt-8 max-w-3xl">
            <p className="text-sm font-semibold tracking-wide text-[#36A9A5]">
              KLINIK SAGRAHA HUSADA
            </p>

            <h1 className="mt-3 text-3xl font-bold tracking-tight text-[#123B70] sm:text-4xl">
              Layanan Umum
            </h1>

            <p className="mt-4 text-sm leading-7 text-slate-600 sm:text-base">
              Menyediakan berbagai layanan
              pemeriksaan kesehatan, konsultasi medis, dan
              pemeriksaan penunjang. Berikut merupakan informasi
              mengenai jenis layanan yang tersedia.
            </p>
          </div>

          <div className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {serviceCategories.map((category) => {
              const Icon = category.icon;
              const isBlue = category.color === "blue";

              return (
                <article
                  key={category.title}
                  className="rounded-2xl border border-[#E1EAF3] bg-white p-5 shadow-sm sm:p-6"
                >
                  <div
                    className={`flex h-12 w-12 items-center justify-center rounded-xl ${
                      isBlue
                        ? "bg-[#EAF3FA] text-[#2878B9]"
                        : "bg-[#E5F7F5] text-[#249C98]"
                    }`}
                  >
                    <Icon size={25} />
                  </div>

                  <h2 className="mt-5 text-lg font-bold leading-snug text-[#123B70]">
                    {category.title}
                  </h2>

                  <p className="mt-2 text-sm leading-6 text-slate-500">
                    {category.description}
                  </p>

                  <div className="mt-5 border-t border-[#EAF0F5] pt-4">
                    <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">
                      Cakupan Layanan
                    </p>

                    <ul className="mt-3 space-y-2">
                      {category.services.map((service) => (
                        <li
                          key={service}
                          className="flex items-start gap-2 text-sm leading-5 text-slate-600"
                        >
                          <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-[#36B7B0]" />
                          {service}
                        </li>
                      ))}
                    </ul>
                  </div>
                </article>
              );
            })}
          </div>

          <div className="mt-10 border-t border-[#DCE8F3] pt-6">
            <p className="text-center text-xs leading-6 text-slate-500">
              Informasi layanan Klinik Sagraha Husada.
              Ketersediaan pemeriksaan mengikuti fasilitas dan
              ketentuan operasional klinik.
            </p>
          </div>
        </section>
      </main>
    </>
  );
}
