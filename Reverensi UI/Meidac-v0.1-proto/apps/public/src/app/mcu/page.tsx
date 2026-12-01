
import Link from "next/link";
import {
  ArrowLeft,
  Wind,
  Ear,
  Activity,
  ScanLine,
  FlaskConical,
  Eye,
  Stethoscope,
  TestTube,
  ClipboardList,
} from "lucide-react";
import type { LucideIcon } from "lucide-react";

import PatientHeader from "@/components/PatientHeader";

type ServiceCategory = {
  title: string;
  description: string;
  icon: LucideIcon;
  color: "blue" | "turquoise";
  availability?: string;
  services: string[];
};

const serviceCategories: ServiceCategory[] = [
  {
    title: "Spirometri",
    description:
      "Pemeriksaan fungsi paru-paru untuk menilai kapasitas dan aliran udara pernapasan.",
    icon: Wind,
    color: "blue",
    services: [
      "Pengukuran kapasitas paru",
      "Evaluasi fungsi pernapasan",
    ],
  },
  {
    title: "Audiometri",
    description:
      "Pemeriksaan kemampuan pendengaran untuk mengetahui tingkat sensitivitas terhadap suara.",
    icon: Ear,
    color: "turquoise",
    services: [
      "Pemeriksaan ambang pendengaran",
      "Evaluasi fungsi pendengaran",
    ],
  },
  {
    title: "Pemeriksaan Jantung",
    description:
      "Pemeriksaan untuk mengevaluasi aktivitas listrik dan respons jantung terhadap aktivitas fisik.",
    icon: Activity,
    color: "blue",
    services: [
      "Elektrokardiografi (EKG)",
      "Treadmill Test",
    ],
  },
  {
    title: "Radiologi",
    description:
      "Pemeriksaan menggunakan teknologi pencitraan untuk membantu evaluasi kondisi organ tubuh.",
    icon: ScanLine,
    color: "turquoise",
    services: [
      "X-Ray",
      "Foto Rontgen Dada",
    ],
  },
  {
    title: "Pemeriksaan Laboratorium",
    description:
      "Pemeriksaan sampel darah, urine, dan spesimen lainnya untuk mendukung evaluasi kondisi kesehatan.",
    icon: FlaskConical,
    color: "blue",
    services: [
      "Hematologi",
      "Pemeriksaan gula darah",
      "Kolesterol dan lemak darah",
      "Fungsi hati dan ginjal",
      "Asam urat",
      "Pemeriksaan urine",
      "Pemeriksaan hormon",
      "Pemeriksaan laboratorium lainnya",
    ],
  },
  {
    title: "Pemeriksaan Mata",
    description:
      "Pemeriksaan fungsi penglihatan untuk mengetahui ketajaman dan kondisi penglihatan.",
    icon: Eye,
    color: "turquoise",
    services: [
      "Pemeriksaan Visus",
      "Pemeriksaan Buta Warna",
    ],
  },
  {
    title: "Pemeriksaan Fisik dan Tanda Vital",
    description:
      "Pemeriksaan kondisi fisik dan parameter dasar kesehatan oleh tenaga medis.",
    icon: Stethoscope,
    color: "blue",
    services: [
      "Pemeriksaan fisik oleh dokter",
      "Tekanan darah",
      "Denyut nadi",
      "Suhu tubuh",
      "Tinggi dan berat badan",
      "Pemeriksaan fisik lainnya",
    ],
  },
  {
    title: "Pemeriksaan Narkoba dan Alkohol",
    description:
      "Pemeriksaan untuk mendeteksi keberadaan zat tertentu dalam tubuh sesuai kebutuhan pemeriksaan.",
    icon: TestTube,
    color: "turquoise",
    services: [
      "Pemeriksaan narkoba",
      "Pemeriksaan alkohol",
      "Pemeriksaan zat lainnya",
    ],
  },
  {
    title: "Pemeriksaan Tambahan Lainnya",
    description:
      "Berbagai pemeriksaan tambahan yang dapat disesuaikan dengan kebutuhan pasien dan persyaratan perusahaan.",
    icon: ClipboardList,
    color: "blue",
    services: [
      "Pemeriksaan sesuai kebutuhan MCU",
      "Pemeriksaan berdasarkan persyaratan pekerjaan",
      "Pemeriksaan tambahan lainnya",
    ],
  },
];

export default function MCUPage() {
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
              Medical Check Up (MCU)
            </h1>

            <p className="mt-4 text-sm leading-7 text-slate-600 sm:text-base">
              Klinik Sagraha Husada menyediakan layanan
              pemeriksaan kesehatan untuk membantu mengevaluasi
              kondisi kesehatan individu maupun pekerja.
              Pemeriksaan dapat mencakup berbagai metode
              diagnostik, pemeriksaan laboratorium, dan
              pemeriksaan fisik sesuai kebutuhan.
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

                  {category.availability && (
                    <p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs leading-5 text-amber-800">
                      {category.availability}
                    </p>
                  )}

                  <div className="mt-5 border-t border-[#EAF0F5] pt-4">
                    <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">
                      Cakupan Pemeriksaan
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
              Informasi layanan Medical Check Up Klinik Sagraha
              Husada. Jenis dan cakupan pemeriksaan dapat
              disesuaikan dengan paket MCU serta kebutuhan
              pemeriksaan.
            </p>
          </div>
        </section>
      </main>
    </>
  );
}
