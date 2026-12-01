
interface PatientAddress {
  address?: string;
  village?: string;
  district?: string;
  regency?: string;
  province?: string;
}

interface PatientData {
  fullName: string;
  nik: string;
  birthPlace?: string;
  birthDate?: string;
  gender?: string;
  address?: PatientAddress;
  companyName?: string;
  position?: string;
}

interface ConsentDocumentProps {
  documentNumber: string;
  title: string;
  patient: PatientData;
  paragraphs: string[];
  signatureData?: string | null;
  dateLabel?: string;
  decisionLabel?: string;
}

export default function ConsentDocument({
  documentNumber,
  title,
  patient,
  paragraphs,
  signatureData,
  dateLabel = "-",
  decisionLabel = "SETUJU",
}: ConsentDocumentProps) {
  const address = patient.address;

  const fullAddress = [
    address?.address,
    address?.village,
    address?.district,
    address?.regency,
    address?.province,
  ]
    .filter(Boolean)
    .join(", ");

  const formatBirthDate = (value?: string) => {
    if (!value) return "-";

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) return value;

    return new Intl.DateTimeFormat("id-ID", {
      day: "2-digit",
      month: "long",
      year: "numeric",
      timeZone: "UTC",
    }).format(date);
  };

  return (
    <article className="mx-auto w-full max-w-[210mm] overflow-hidden bg-white text-slate-800 shadow-md print:max-w-none print:shadow-none">
      <div className="min-h-[297mm] px-8 py-9 sm:px-12 sm:py-12 print:min-h-0 print:px-12 print:py-10">


        {/* KOP SURAT */}
        <header>
          <div className="flex justify-end">
            <img
              src="/logo-klinik-sagraha.png"
              alt="Logo Klinik Sagraha Husada"
              className="h-auto w-[190px] max-w-[20%] object-contain object-right-top"
            />
          </div>
        </header>


        {/* JUDUL DOKUMEN */}
        <section className="py-3 text-center">
          <h1 className="mt-1 text-xl uppercase leading-snug text-[#163B68]">
            {title}
          </h1>
        </section>

        {/* IDENTITAS PASIEN */}
        <section className="mb-7">
          <h3 className="mb-4 border-b border-slate-200 pb-2 text-sm font-bold uppercase tracking-wide text-[#163B68]">
            Identitas Pasien
          </h3>

          <div className="grid grid-cols-[125px_1fr] gap-x-3 gap-y-2 text-sm">
            <span className="text-slate-500">Nama lengkap</span>
            <span className="font-semibold">{patient.fullName}</span>

            <span className="text-slate-500">NIK</span>
            <span>{patient.nik}</span>

            <span className="text-slate-500">Tempat, tanggal lahir</span>
            <span>
              {[patient.birthPlace, formatBirthDate(patient.birthDate)]
                .filter(Boolean)
                .join(", ")}
            </span>

            <span className="text-slate-500">Jenis kelamin</span>
            <span>{patient.gender || "-"}</span>

            <span className="text-slate-500">Alamat</span>
            <span className="leading-5">{fullAddress || "-"}</span>

            <span className="text-slate-500">Perusahaan</span>
            <span>{patient.companyName || "-"}</span>

            <span className="text-slate-500">Posisi</span>
            <span>{patient.position || "-"}</span>
          </div>
        </section>

        {/* ISI DOKUMEN */}
        <section className="mb-8">
          <h3 className="mb-4 border-b border-slate-200 pb-2 text-sm font-bold uppercase tracking-wide text-[#163B68]">
            Pernyataan Persetujuan
          </h3>

          <div className="space-y-4 text-sm leading-7 text-justify">
            {paragraphs.map((paragraph, index) => (
              <p key={index}>{paragraph}</p>
            ))}
          </div>
        </section>

        {/* KEPUTUSAN PASIEN */}
        <section className="mb-8 rounded-lg border border-slate-200 p-4">
          <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">
            Keputusan Pasien
          </p>

          <p className="mt-2 text-sm font-bold text-[#163B68]">
            {decisionLabel}
          </p>
        </section>

        {/* TANDA TANGAN */}
        <section className="ml-auto w-64 text-center">
          <p className="text-sm text-slate-700">
            Tangofa, {dateLabel}
          </p>

          <p className="mt-1 text-sm text-slate-700">
            Pasien yang menyatakan,
          </p>

          <div className="mt-3 flex h-24 items-center justify-center">
            {signatureData ? (
              <img
                src={signatureData}
                alt="Tanda tangan pasien"
                className="max-h-24 max-w-full object-contain"
              />
            ) : (
              <span className="text-xs text-slate-300">
                Tanda tangan belum tersedia
              </span>
            )}
          </div>

          <p className="border-t border-slate-700 pt-2 text-sm font-bold text-[#163B68]">
            {patient.fullName}
          </p>
        </section>

        {/* FOOTER DOKUMEN */}
        <footer className="mt-12 border-t border-slate-200 pt-3">
          <p className="text-center text-[10px] leading-5 text-slate-400">
            Dokumen persetujuan pasien Klinik Sagraha Husada.
            Dokumen ini merupakan bagian dari catatan pelayanan kesehatan.
          </p>
        </footer>
      </div>
    </article>
  );
}
