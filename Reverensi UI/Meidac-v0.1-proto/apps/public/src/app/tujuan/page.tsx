
"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import PatientHeader from "@/components/PatientHeader";

type VisitPurpose = "MCU" | "GENERAL";

export default function TujuanPage() {
    const router = useRouter();

    const [loading, setLoading] = useState<VisitPurpose | null>(null);
    const [message, setMessage] = useState("");

    async function handleSelectPurpose(purpose: VisitPurpose) {
        setLoading(purpose);
        setMessage("");

        try {
            const response = await fetch("/api/visit", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                },
                body: JSON.stringify({ purpose }),
            });

            const result = await response.json();

            if (!response.ok) {
                setMessage(
                    result.message || "Gagal menyimpan tujuan kunjungan."
                );
                return;
            }

            const visitId = result.data?.visitId;

            if (!visitId) {
                setMessage(
                    "Kunjungan berhasil dibuat, tetapi ID kunjungan tidak ditemukan. Silakan coba kembali."
                );
                return;
            }

            router.push(
                `/consent?visitId=${encodeURIComponent(visitId)}`
            );
        } catch {
            setMessage(
                "Tidak dapat menghubungi server. Silakan coba kembali."
            );
        } finally {
            setLoading(null);
        }
    }

    return (
        <main className="flex min-h-screen flex-col bg-[#F5F8FC]">
            {/* Header bersama */}
            <PatientHeader />

            {/* Main Content */}
            <section className="flex flex-1 items-start justify-center px-5 pb-8 pt-10 sm:px-8 sm:pt-12">
                <div className="w-full max-w-2xl">

                    {/* Heading */}
                    <div className="mb-5 text-center">
                        <div className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-[#245BA8]">
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                className="h-6 w-6"
                                stroke="currentColor"
                                strokeWidth="1.7"
                            >
                                <circle cx="12" cy="12" r="9" />
                                <path
                                    d="M12 7v5l3 2"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                />
                            </svg>
                        </div>

                        <p className="mb-1 text-[11px] font-semibold uppercase tracking-[0.2em] text-[#3675B9]">
                            Patient Portal
                        </p>

                        <h1 className="text-2xl font-bold tracking-tight text-[#163B68] sm:text-3xl">
                            Tujuan Kunjungan
                        </h1>

                        <p className="mt-2 text-sm text-slate-500">
                            Silakan pilih layanan kesehatan yang ingin Anda gunakan.
                        </p>
                    </div>

                    {/* Service Cards */}
                    <div className="space-y-3">

                        {/* MCU */}
                        <button
                            type="button"
                            disabled={loading !== null}
                            onClick={() => handleSelectPurpose("MCU")}
                            className="group w-full rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-sm transition duration-200 hover:border-blue-300 hover:shadow-md disabled:cursor-not-allowed disabled:opacity-60 sm:p-5"
                        >
                            <div className="flex items-center gap-4">
                                <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#245BA8] transition group-hover:bg-[#163B68] group-hover:text-white">
                                    {loading === "MCU" ? (
                                        <span className="h-5 w-5 animate-spin rounded-full border-2 border-current border-t-transparent" />
                                    ) : (
                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            className="h-6 w-6"
                                            stroke="currentColor"
                                            strokeWidth="1.7"
                                        >
                                            <path
                                                d="M8 3h8a2 2 0 0 1 2 2v16H6V5a2 2 0 0 1 2-2Z"
                                                strokeLinejoin="round"
                                            />
                                            <path
                                                d="M9 8h6M9 12h6M9 16h3"
                                                strokeLinecap="round"
                                            />
                                            <path
                                                d="M12 6v4m-2-2h4"
                                                strokeLinecap="round"
                                            />
                                        </svg>
                                    )}
                                </div>

                                <div className="min-w-0 flex-1">
                                    <h2 className="text-base font-bold text-[#163B68] sm:text-lg">
                                        Medical Check Up (MCU)
                                    </h2>
                                    <p className="mt-1 text-sm leading-5 text-slate-500">
                                        Pemeriksaan kesehatan menyeluruh untuk kebutuhan MCU.
                                    </p>
                                </div>

                                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-50 text-slate-400 transition group-hover:bg-blue-50 group-hover:text-[#245BA8]">
                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        className="h-5 w-5"
                                        stroke="currentColor"
                                        strokeWidth="1.8"
                                    >
                                        <path
                                            d="m9 18 6-6-6-6"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                        />
                                    </svg>
                                </div>
                            </div>

                            <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-3">
                                <span className="text-xs font-semibold text-[#3675B9]">
                                    {loading === "MCU"
                                        ? "Memproses kunjungan..."
                                        : "Pilih layanan MCU"}
                                </span>
                                <span className="text-xs text-slate-400">
                                    Pemeriksaan kesehatan
                                </span>
                            </div>
                        </button>

                        {/* GENERAL */}
                        <button
                            type="button"
                            disabled={loading !== null}
                            onClick={() => handleSelectPurpose("GENERAL")}
                            className="group w-full rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-sm transition duration-200 hover:border-blue-300 hover:shadow-md disabled:cursor-not-allowed disabled:opacity-60 sm:p-5"
                        >
                            <div className="flex items-center gap-4">
                                <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#245BA8] transition group-hover:bg-[#163B68] group-hover:text-white">
                                    {loading === "GENERAL" ? (
                                        <span className="h-5 w-5 animate-spin rounded-full border-2 border-current border-t-transparent" />
                                    ) : (
                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            className="h-6 w-6"
                                            stroke="currentColor"
                                            strokeWidth="1.7"
                                        >
                                            <path
                                                d="M4 20v-1a8 8 0 0 1 16 0v1"
                                                strokeLinecap="round"
                                            />
                                            <circle cx="12" cy="8" r="4" />
                                            <path
                                                d="M12 15v5m-2.5-2.5h5"
                                                strokeLinecap="round"
                                            />
                                        </svg>
                                    )}
                                </div>

                                <div className="min-w-0 flex-1">
                                    <h2 className="text-base font-bold text-[#163B68] sm:text-lg">
                                        Pelayanan Umum
                                    </h2>
                                    <p className="mt-1 text-sm leading-5 text-slate-500">
                                        Konsultasi dengan dokter dan pemeriksaan kesehatan umum.
                                    </p>
                                </div>

                                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-50 text-slate-400 transition group-hover:bg-blue-50 group-hover:text-[#245BA8]">
                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        className="h-5 w-5"
                                        stroke="currentColor"
                                        strokeWidth="1.8"
                                    >
                                        <path
                                            d="m9 18 6-6-6-6"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                        />
                                    </svg>
                                </div>
                            </div>

                            <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-3">
                                <span className="text-xs font-semibold text-[#3675B9]">
                                    {loading === "GENERAL"
                                        ? "Memproses kunjungan..."
                                        : "Pilih pelayanan umum"}
                                </span>
                                <span className="text-xs text-slate-400">
                                    Konsultasi dokter
                                </span>
                            </div>
                        </button>
                    </div>

                    {/* Error Message */}
                    {message && (
                        <div
                            role="alert"
                            className="mt-4 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700"
                        >
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                className="mt-0.5 h-5 w-5 shrink-0"
                                stroke="currentColor"
                                strokeWidth="1.8"
                            >
                                <circle cx="12" cy="12" r="9" />
                                <path
                                    d="M12 8v4m0 4h.01"
                                    strokeLinecap="round"
                                />
                            </svg>
                            <p>{message}</p>
                        </div>
                    )}

                    {/* Information */}
                    <div className="mt-4 flex items-start gap-3 rounded-xl bg-blue-50/80 p-3">
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            className="mt-0.5 h-5 w-5 shrink-0 text-[#3675B9]"
                            stroke="currentColor"
                            strokeWidth="1.7"
                        >
                            <circle cx="12" cy="12" r="9" />
                            <path
                                d="M12 11v5m0-8h.01"
                                strokeLinecap="round"
                            />
                        </svg>

                        <p className="text-xs leading-5 text-slate-600">
                            Pastikan Anda memilih layanan yang sesuai dengan kebutuhan
                            kunjungan. Setelah memilih, Anda akan diarahkan untuk mengisi
                            persetujuan pemeriksaan.
                        </p>
                    </div>

                </div>
            </section>
        </main>
    );
}
