
"use client";

import { Suspense } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import {
  ClipboardList,
  HeartPulse,
  Pill,
  ChevronRight,
  FileText,
  CheckCircle2,
  Clock3,
  ShieldCheck,
  AlertCircle,
} from "lucide-react";

import PatientHeader from "@/components/PatientHeader";
import ConsentSignature from "@/components/consent/ConsentSignature";
import ConsentPreview from "@/components/consent/ConsentPreview";
import { useConsent } from "@/components/consent/ConsentContext";

import type {
  ConsentDecision,
  HIVConsentDecision,
} from "@/components/consent/ConsentContext";

type DecisionValue = "AGREE" | "DISAGREE" | "DECLINE";

interface ConsentItem {
  number: string;
  title: string;
  description: string;
  href: string;
  icon: typeof ClipboardList;
  decision: DecisionValue | null;
  onChange: (value: DecisionValue) => void;
  options: {
    label: string;
    value: DecisionValue;
  }[];
  name: string;
}

function ConsentContent() {
  const searchParams = useSearchParams();
  const visitId = searchParams.get("visitId");

  const {
    mcuConsent,
    hivTestConsent,
    narcoticsConsent,
    setMcuConsent,
    setHivTestConsent,
    setNarcoticsConsent,
    signatureData,
    setSignatureData,
    isPreviewOpen,
    setIsPreviewOpen,
  } = useConsent();

  const consentItems: ConsentItem[] = [
    {
      number: "01",
      title: "Informed Consent MCU",
      description:
        "Informasi mengenai pemeriksaan Medical Check Up, tujuan pemeriksaan, serta persetujuan pasien.",
      href: "/consent/mcu",
      icon: ClipboardList,
      decision: mcuConsent,
      onChange: (value) => {
        if (value === "AGREE" || value === "DISAGREE") {
          setMcuConsent(value as ConsentDecision);
        }
      },
      options: [
        { label: "Setuju", value: "AGREE" },
        { label: "Tidak Setuju", value: "DISAGREE" },
      ],
      name: "mcuConsent",
    },
    {
      number: "02",
      title: "Persetujuan Pemeriksaan HIV",
      description:
        "Informasi mengenai pemeriksaan HIV, tujuan pemeriksaan, dan kerahasiaan hasil.",
      href: "/consent/hiv",
      icon: HeartPulse,
      decision: hivTestConsent,
      onChange: (value) => {
        if (value === "AGREE" || value === "DECLINE") {
          setHivTestConsent(value as HIVConsentDecision);
        }
      },
      options: [
        { label: "Setuju", value: "AGREE" },
        { label: "Tidak Setuju", value: "DECLINE" },
      ],
      name: "hivTestConsent",
    },
    {
      number: "03",
      title: "Persetujuan Pemeriksaan Narkoba",
      description:
        "Pernyataan persetujuan pemeriksaan Narkoba dan penyampaian hasil pemeriksaan.",
      href: "/consent/narkoba",
      icon: Pill,
      decision: narcoticsConsent,
      onChange: (value) => {
        if (value === "AGREE" || value === "DISAGREE") {
          setNarcoticsConsent(value as ConsentDecision);
        }
      },
      options: [
        { label: "Setuju", value: "AGREE" },
        { label: "Tidak Setuju", value: "DISAGREE" },
      ],
      name: "narcoticsConsent",
    },
  ];

  const completedCount = consentItems.filter(
    (item) => item.decision !== null
  ).length;

  const allCompleted = completedCount === consentItems.length;

  const getDocumentUrl = (href: string) => {
    if (!visitId) return href;

    return `${href}?visitId=${encodeURIComponent(visitId)}`;
  };

  if (isPreviewOpen && signatureData) {
    return (
      <ConsentPreview
        signatureData={signatureData}
        visitId={visitId}
        mcuConsent={mcuConsent}
        hivTestConsent={hivTestConsent}
        narcoticsConsent={narcoticsConsent}
        onBack={() => setIsPreviewOpen(false)}
      />
    );
  }

  return (
    <main className="min-h-screen bg-[#F5F8FC]">
      <PatientHeader />

      <section className="px-5 pb-10 pt-7 sm:px-8 sm:pt-9">
        <div className="mx-auto w-full max-w-3xl">

          {/* Page Heading */}
          <div className="mb-6">
            <div className="mb-3 flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-[#245BA8]">
              <ShieldCheck size={23} />
            </div>

            <p className="mb-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-[#3675B9]">
              Tahap Pendaftaran
            </p>

            <h1 className="text-2xl font-bold tracking-tight text-[#163B68] sm:text-3xl">
              Persetujuan Pasien
            </h1>

            <p className="mt-2 max-w-2xl text-sm leading-6 text-slate-500">
              Silakan membaca setiap dokumen dan menentukan pilihan
              sesuai pemahaman serta kehendak Anda.
            </p>
          </div>

          {/* Instructions */}
          <div className="mb-5 flex items-start gap-3 rounded-xl border border-blue-100 bg-blue-50/80 p-4">
            <FileText
              size={20}
              className="mt-0.5 shrink-0 text-[#245BA8]"
            />

            <div>
              <p className="text-sm font-semibold text-[#163B68]">
                Petunjuk pengisian
              </p>

              <p className="mt-1 text-sm leading-5 text-slate-600">
                Buka setiap dokumen untuk membaca informasinya.
                Setelah itu, pilih Setuju atau Tidak Setuju pada
                masing-masing persetujuan.
              </p>
            </div>
          </div>

          {/* Progress */}
          <section className="mb-4 rounded-xl border border-slate-200 bg-white p-4">
            <div className="flex items-center justify-between gap-3">
              <div>
                <h2 className="text-sm font-bold text-[#163B68]">
                  Daftar Persetujuan
                </h2>

                <p className="mt-1 text-xs text-slate-500">
                  Lengkapi seluruh pilihan untuk melanjutkan.
                </p>
              </div>

              <span className="shrink-0 rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-[#245BA8]">
                {completedCount} dari 3
              </span>
            </div>

            <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100">
              <div
                className="h-full rounded-full bg-[#3675B9] transition-all duration-300"
                style={{
                  width: `${(completedCount / 3) * 100}%`,
                }}
              />
            </div>
          </section>

          {/* Consent Cards */}
          <div className="space-y-3">
            {consentItems.map((item) => {
              const Icon = item.icon;
              const isSelected = item.decision !== null;

              return (
                <article
                  key={item.name}
                  className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5"
                >
                  <div className="flex items-start gap-3">
                    <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#245BA8]">
                      <Icon size={21} />
                    </div>

                    <div className="min-w-0 flex-1">
                      <div className="mb-1 flex flex-wrap items-center gap-2">
                        <span className="text-[11px] font-bold text-[#3675B9]">
                          {item.number}
                        </span>

                        {isSelected ? (
                          <span className="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700">
                            <CheckCircle2 size={13} />
                            Sudah dipilih
                          </span>
                        ) : (
                          <span className="inline-flex items-center gap-1 text-[11px] text-slate-400">
                            <Clock3 size={13} />
                            Belum dipilih
                          </span>
                        )}
                      </div>

                      <h3 className="text-base font-bold leading-6 text-[#163B68]">
                        {item.title}
                      </h3>

                      <p className="mt-1 text-sm leading-5 text-slate-500">
                        {item.description}
                      </p>

                      <Link
                        href={getDocumentUrl(item.href)}
                        className="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-[#245BA8] transition hover:text-[#163B68]"
                      >
                        Baca dokumen
                        <ChevronRight size={16} />
                      </Link>
                    </div>
                  </div>

                  <fieldset className="mt-4 border-t border-slate-100 pt-3">
                    <legend className="mb-2 text-xs font-medium text-slate-500">
                      Pilihan persetujuan
                    </legend>

                    <div className="flex flex-wrap gap-2">
                      {item.options.map((option) => {
                        const checked =
                          item.decision === option.value;

                        return (
                          <label
                            key={option.value}
                            className={`inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2.5 text-sm transition ${
                              checked
                                ? "border-[#3675B9] bg-blue-50 font-semibold text-[#163B68]"
                                : "border-slate-200 text-slate-600 hover:border-blue-300"
                            }`}
                          >
                            <input
                              type="radio"
                              name={item.name}
                              value={option.value}
                              checked={checked}
                              onChange={() =>
                                item.onChange(option.value)
                              }
                              className="h-4 w-4 accent-[#245BA8]"
                            />

                            {option.label}
                          </label>
                        );
                      })}
                    </div>
                  </fieldset>
                </article>
              );
            })}
          </div>

          {/* Next Step Information */}
          <section className="mt-5 rounded-xl border border-slate-200 bg-white p-4">
            <div className="flex items-start gap-3">
              <CheckCircle2
                size={20}
                className="mt-0.5 shrink-0 text-[#245BA8]"
              />

              <div>
                <h2 className="text-sm font-bold text-[#163B68]">
                  Langkah selanjutnya
                </h2>

                <p className="mt-1 text-sm leading-5 text-slate-500">
                  Setelah seluruh pilihan diberikan, Anda akan
                  diminta membubuhkan tanda tangan digital dan
                  memeriksa kembali dokumen persetujuan.
                </p>
              </div>
            </div>
          </section>

          {/* Signature */}
          {allCompleted ? (
            <ConsentSignature
              onPreview={(signature) => {
                setSignatureData(signature);
                setIsPreviewOpen(true);
              }}
            />
          ) : (
            <div className="mt-5 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
              <AlertCircle
                size={19}
                className="mt-0.5 shrink-0 text-amber-600"
              />

              <p className="text-sm leading-5 text-amber-800">
                Silakan lengkapi {3 - completedCount} pilihan
                persetujuan yang belum diisi sebelum melanjutkan
                ke tanda tangan digital.
              </p>
            </div>
          )}

          {/* Footer */}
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

export default function ConsentPage() {
  return (
    <Suspense
      fallback={
        <main className="min-h-screen bg-[#F5F8FC]">
          <PatientHeader />
          <div className="px-5 py-10 text-center text-sm text-slate-500">
            Memuat halaman persetujuan...
          </div>
        </main>
      }
    >
      <ConsentContent />
    </Suspense>
  );
}
