
"use client";

import { useRouter } from "next/navigation";
import PatientHeader from "@/components/PatientHeader";
import ConsentDocument from "@/components/consent/ConsentDocument";

import {
  ArrowLeft,
  ArrowRight,
  CheckCircle2,
  AlertCircle,
  FileText,
  ShieldCheck,
} from "lucide-react";

interface ConsentPreviewProps {
  visitId: string | null;
  signatureData: string;
  mcuConsent: "AGREE" | "DISAGREE" | null;
  hivTestConsent: "AGREE" | "DECLINE" | null;
  narcoticsConsent: "AGREE" | "DISAGREE" | null;
  onBack: () => void;
}

const patient = {
  fullName: "Data pasien belum tersedia",
  nik: "-",
  birthPlace: "-",
  gender: "-",
  address: {
    address: "-",
  },
  companyName: "-",
  position: "-",
};

const documents = [
  {
    id: "mcu",
    number: "DOKUMEN PERSETUJUAN 1",
    title: "Pernyataan Persetujuan Pemeriksaan Kesehatan",
    description: "Informed Consent MCU",
    paragraphs: [
      "Untuk memenuhi dan sesuai dengan peraturan perundang-undangan khususnya Kepmen 1827.K.30.MEM.2018, jika setiap pekerja wajib melakukan pemeriksaan kesehatan, maka dengan ini menyatakan hal-hal sebagai berikut:",

      "Bahwa semua informasi dan penjelasan yang saya berikan sehubungan dengan proses pemeriksaan kesehatan atau Medical Check Up (MCU) yang dipersyaratkan oleh Klinik Sagraha Husada Medika adalah benar adanya dan saya bersedia menerima segala konsekuensi yang diberikan oleh Klinik Sagraha Husada Medika apabila ternyata di kemudian hari penjelasan yang saya berikan tersebut tidak benar, baik sebagian maupun seluruhnya.",

      "Menyetujui dan tidak keberatan apabila seluruh hasil dan informasi pemeriksaan kesehatan atau Medical Check Up, termasuk isi dari informasi rekam medis, yang dilakukan terhadap diri saya disampaikan oleh dokter pemeriksa kepada perwakilan yang berwenang di Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja untuk dipergunakan bagi keperluan dan kepentingan Keselamatan dan Kesehatan Kerja di Klinik Sagraha Husada Medika sepenuhnya.",

      "Mengakui dan menerima bahwa MCU yang dipersyaratkan oleh Klinik Sagraha Husada Medika merupakan bagian tidak terpisahkan dari operasional di Klinik Sagraha Husada Medika, sehingga hasil dan kesimpulan akhir dari MCU sepenuhnya menjadi hak dan wewenang Klinik Sagraha Husada Medika.",

      "Untuk selanjutnya dan seterusnya, menyetujui dan tidak keberatan apabila seluruh informasi rekam medis tentang keadaan kesehatan dan penyakit saya untuk diketahui oleh perwakilan yang berwenang di Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja untuk dipergunakan bagi keperluan dan kepentingan sumber daya manusia dan Keselamatan dan Kesehatan Kerja di Klinik Sagraha Husada Medika sepenuhnya.",

      "Membebaskan Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja dan tidak akan pada waktu kapanpun sekarang maupun pada masa depan, mengajukan gugatan ataupun tuntutan baik perdata maupun pidana atau dalam bentuk apapun mengenai hal ini terhadap Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja termasuk para direksi, komisaris, manager, staff, dan para karyawan lainnya termasuk tetapi tidak terbatas pada pengadilan hubungan industrial, pengadilan negeri, pengadilan lainnya, atau dalam persidangan apapun atau lembaga apapun sehubungan dengan hal-hal tersebut di atas.",

      "Demikian Pernyataan ini saya buat secara sadar, tanpa adanya paksaan ataupun tekanan dari pihak manapun.",
    ],
  },
  {
    id: "hiv",
    number: "DOKUMEN PERSETUJUAN 2",
    title: "Persetujuan Pemeriksaan HIV",
    description: "Persetujuan Pemeriksaan HIV",
    paragraphs: [
      "Pemeriksaan HIV merupakan pemeriksaan untuk mengetahui ada atau tidaknya infeksi Human Immunodeficiency Virus (HIV) dalam tubuh seseorang.",

      "Pemeriksaan dilakukan sesuai dengan prosedur dan ketentuan pelayanan kesehatan yang berlaku. Petugas kesehatan akan memberikan penjelasan mengenai pemeriksaan sebelum tindakan dilakukan.",

      "Hasil pemeriksaan merupakan informasi kesehatan pribadi yang bersifat rahasia dan harus dijaga kerahasiaannya sesuai dengan ketentuan peraturan perundang-undangan.",

      "Apabila terdapat hasil pemeriksaan yang memerlukan tindak lanjut, petugas kesehatan akan memberikan informasi dan arahan sesuai prosedur pelayanan kesehatan.",
    ],
  },
  {
    id: "narcotics",
    number: "DOKUMEN PERSETUJUAN 4",
    title: "Pernyataan Persetujuan Pemeriksaan Narkoba",
    description: "Persetujuan Pemeriksaan Narkoba",
    paragraphs: [
      "Saya setuju untuk menjalani pemeriksaan kesehatan, baik secara fisik maupun laboratorium, termasuk pemeriksaan Narkoba oleh Klinik Sagraha Husada Medika.",

      "Saya setuju bahwa hasil pemeriksaan Narkoba dapat disampaikan kepada pihak yang berkepentingan sesuai dengan tujuan pemeriksaan dan kebutuhan saya.",
    ],
  },
];

export default function ConsentPreview({
  visitId,
  signatureData,
  mcuConsent,
  hivTestConsent,
  narcoticsConsent,
  onBack,
}: ConsentPreviewProps) {
  const router = useRouter();

  const decisions = [
    {
      id: "mcu",
      title: "Informed Consent MCU",
      decision: mcuConsent,
    },
    {
      id: "hiv",
      title: "Pemeriksaan HIV",
      decision: hivTestConsent,
    },
    {
      id: "narcotics",
      title: "Pemeriksaan Narkoba",
      decision: narcoticsConsent,
    },
  ];

  const approvedDocuments = documents.filter((document) => {
    if (document.id === "mcu") return mcuConsent === "AGREE";
    if (document.id === "hiv") return hivTestConsent === "AGREE";
    if (document.id === "narcotics") {
      return narcoticsConsent === "AGREE";
    }
    return false;
  });

  const hasDeclined = decisions.some(
    (item) =>
      item.decision === "DISAGREE" ||
      item.decision === "DECLINE"
  );

  const getDecisionLabel = (decision: string | null) => {
    if (decision === "AGREE") return "Setuju";

    if (decision === "DISAGREE" || decision === "DECLINE") {
      return "Tidak Setuju";
    }

    return "Belum dipilih";
  };

  const handleSubmit = () => {
    if (!visitId || !signatureData) return;

    router.push(
      `/antrian?visitId=${encodeURIComponent(visitId)}`
    );
  };

  return (
    <main className="min-h-screen bg-[#F5F8FC]">
      <PatientHeader />

      <section className="px-4 py-7 sm:px-8 sm:py-10">
        <div className="mx-auto max-w-4xl">

          {/* HEADING */}
          <div className="mb-6">
            <div className="mb-3 flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-[#245BA8]">
              <ShieldCheck size={23} />
            </div>

            <p className="text-[11px] font-semibold uppercase tracking-[0.18em] text-[#3675B9]">
              Tahap Pendaftaran
            </p>

            <h1 className="mt-1 text-2xl font-bold text-[#163B68] sm:text-3xl">
              Preview Dokumen Persetujuan
            </h1>

            <p className="mt-2 text-sm leading-6 text-slate-500">
              Periksa kembali keputusan dan dokumen persetujuan Anda
              sebelum melanjutkan.
            </p>
          </div>

          {/* VISIT ID */}
          <section className="mb-5 rounded-xl border border-slate-200 bg-white p-4">
            <p className="text-xs text-slate-500">
              ID Kunjungan
            </p>

            <p className="mt-1 break-all text-sm font-semibold text-[#163B68]">
              {visitId || "-"}
            </p>
          </section>

          {/* RINGKASAN KEPUTUSAN */}
          <section className="mb-6 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
            <div className="mb-4 flex items-center gap-2">
              <CheckCircle2
                size={19}
                className="text-[#3675B9]"
              />

              <h2 className="font-bold text-[#163B68]">
                Ringkasan Keputusan Pasien
              </h2>
            </div>

            <div className="space-y-3">
              {decisions.map((item) => {
                const agreed = item.decision === "AGREE";

                return (
                  <div
                    key={item.id}
                    className="flex items-center justify-between gap-3 border-b border-slate-100 pb-3 last:border-0 last:pb-0"
                  >
                    <span className="text-sm text-slate-700">
                      {item.title}
                    </span>

                    <span
                      className={`shrink-0 rounded-full px-3 py-1 text-xs font-semibold ${
                        agreed
                          ? "bg-blue-50 text-[#245BA8]"
                          : "bg-amber-50 text-amber-700"
                      }`}
                    >
                      {getDecisionLabel(item.decision)}
                    </span>
                  </div>
                );
              })}
            </div>
          </section>

          {/* DOKUMEN YANG DISETUJUI */}
          <div className="mb-4 flex items-center gap-2">
            <FileText size={19} className="text-[#3675B9]" />

            <h2 className="font-bold text-[#163B68]">
              Dokumen yang Disetujui
            </h2>
          </div>

          {approvedDocuments.length > 0 ? (
            <div className="space-y-8">
              {approvedDocuments.map((document) => (
                <section key={document.id}>
                  <div className="mb-2 flex items-center justify-between gap-2">
                    <p className="text-sm font-semibold text-[#163B68]">
                      {document.description}
                    </p>

                    <span className="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-[#245BA8]">
                      Setuju
                    </span>
                  </div>

                  <ConsentDocument
                    documentNumber={document.number}
                    title={document.title}
                    patient={patient}
                    paragraphs={document.paragraphs}
                    signatureData={signatureData}
                    dateLabel="Tanggal kunjungan"
                    decisionLabel="SETUJU"
                  />
                </section>
              ))}
            </div>
          ) : (
            <div className="rounded-xl border border-slate-200 bg-white p-6 text-center">
              <p className="text-sm text-slate-500">
                Tidak ada dokumen yang dipilih Setuju.
              </p>
            </div>
          )}

          {/* INFORMASI KEPUTUSAN TIDAK SETUJU */}
          {hasDeclined && (
            <section className="mt-8 rounded-xl border border-amber-200 bg-amber-50 p-4">
              <div className="flex items-start gap-3">
                <AlertCircle
                  size={20}
                  className="mt-0.5 shrink-0 text-amber-700"
                />

                <div>
                  <h2 className="text-sm font-bold text-amber-900">
                    Keputusan Tidak Setuju
                  </h2>

                  <p className="mt-1 text-xs leading-5 text-amber-800">
                    Pilihan Tidak Setuju tetap menjadi bagian dari
                    catatan keputusan pasien dan tidak ditampilkan
                    sebagai dokumen yang disetujui.
                  </p>
                </div>
              </div>
            </section>
          )}

          {/* TOMBOL AKSI */}
          <div className="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
            <button
              type="button"
              onClick={onBack}
              className="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-600 transition hover:bg-slate-50"
            >
              <ArrowLeft size={17} />
              Kembali ke Persetujuan
            </button>

            <button
              type="button"
              onClick={handleSubmit}
              disabled={!visitId || !signatureData}
              className="inline-flex items-center justify-center gap-2 rounded-xl bg-[#163B68] px-6 py-3 text-sm font-semibold text-white transition hover:bg-[#102D50] disabled:cursor-not-allowed disabled:opacity-50"
            >
              Konfirmasi & Lanjut ke Antrian
              <ArrowRight size={17} />
            </button>
          </div>

          {/* FOOTER */}
          <footer className="mt-8 border-t border-slate-200 pt-4 text-center">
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
