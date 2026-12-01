
"use client";

import { useEffect, useState } from "react";
import type {
  FocusEvent,
  FormEvent,
  ReactNode,
} from "react";
import Link from "next/link";
import {
  ArrowLeft,
  UserRound,
  MapPin,
  BriefcaseBusiness,
  LockKeyhole,
  LoaderCircle,
  Phone,
  Mail,
  Eye,
  EyeOff,
  Building2,
  Globe,
} from "lucide-react";

import PatientHeader from "@/components/PatientHeader";

type Region = {
  id: string;
  name: string;
};

type FormErrors = Record<string, string>;

const API_URL = "https://www.emsifa.com/api-wilayah-indonesia/v2";

const inputClass =
  "w-full rounded-xl border border-[#DCE5EF] bg-white px-4 py-3 text-sm text-[#123B70] outline-none transition placeholder:text-slate-400 focus:border-[#2878B9] focus:ring-2 focus:ring-[#2878B9]/10";

const selectClass =
  `${inputClass} disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400`;

function getFieldClass(error?: string) {
  return error
    ? `${inputClass} border-red-400 focus:border-red-500 focus:ring-red-100`
    : inputClass;
}

function getSelectClass(error?: string) {
  return error
    ? `${selectClass} border-red-400 focus:border-red-500 focus:ring-red-100`
    : selectClass;
}

async function fetchRegions(
  endpoint: string,
  signal: AbortSignal,
): Promise<Region[]> {
  const response = await fetch(`${API_URL}/${endpoint}.json`, {
    signal,
  });

  if (!response.ok) {
    throw new Error("Gagal mengambil data wilayah.");
  }

  const result: { data: Region[] } = await response.json();
  return result.data;
}

function FormField({
  id,
  label,
  error,
  children,
}: {
  id: string;
  label: string;
  error?: string;
  children: ReactNode;
}) {
  return (
    <div className="space-y-2">
      <label
        htmlFor={id}
        className="block text-sm font-semibold text-[#123B70]"
      >
        {label}
      </label>

      {children}

      {error && (
        <p
          id={`${id}-error`}
          role="alert"
          className="text-xs leading-5 text-red-600"
        >
          {error}
        </p>
      )}
    </div>
  );
}

function SectionHeader({
  icon,
  title,
  description,
}: {
  icon: ReactNode;
  title: string;
  description: string;
}) {
  return (
    <div className="mb-6 flex items-center gap-3 border-b border-[#EAF0F5] pb-5">
      <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#EAF3FA] text-[#2878B9]">
        {icon}
      </div>

      <div>
        <h2 className="font-bold text-[#123B70]">{title}</h2>
        <p className="mt-1 text-xs text-slate-500">{description}</p>
      </div>
    </div>
  );
}

function getTodayDate() {
  const today = new Date();
  const year = today.getFullYear();
  const month = String(today.getMonth() + 1).padStart(2, "0");
  const day = String(today.getDate()).padStart(2, "0");

  return `${year}-${month}-${day}`;
}

function validateField(
  name: string,
  form: HTMLFormElement,
): string {
  const data = new FormData(form);
  const value = String(data.get(name) ?? "").trim();

  switch (name) {
    case "fullName":
      if (!value) return "Nama lengkap wajib diisi.";
      if (value.length < 3) return "Nama minimal 3 karakter.";
      return "";

    case "nik":
      if (!value) return "NIK wajib diisi.";
      if (!/^\d{16}$/.test(value)) {
        return "NIK harus terdiri dari tepat 16 digit angka.";
      }
      return "";

    case "birthPlace":
      if (!value) return "Tempat lahir wajib diisi.";
      return "";

    case "birthDate":
      if (!value) return "Tanggal lahir wajib diisi.";
      if (value > getTodayDate()) {
        return "Tanggal lahir tidak boleh melebihi hari ini.";
      }
      return "";

    case "gender":
      if (!data.get("gender")) {
        return "Silakan pilih jenis kelamin.";
      }
      return "";

    case "nationality":
      if (!value) return "Kewarganegaraan wajib diisi.";
      return "";

    case "address":
      if (!value) return "Alamat lengkap wajib diisi.";
      if (value.length < 5) return "Alamat terlalu singkat.";
      return "";

    case "provinceId":
      if (!value) return "Provinsi wajib dipilih.";
      return "";

    case "regencyId":
      if (!value) return "Kabupaten/kota wajib dipilih.";
      return "";

    case "districtId":
      if (!value) return "Kecamatan wajib dipilih.";
      return "";

    case "villageId":
      if (!value) return "Kelurahan/desa wajib dipilih.";
      return "";

    case "phone": {
      if (!value) return "Nomor WhatsApp wajib diisi.";

      const phone = value.replace(/[\s()-]/g, "");

      if (!/^(?:08|628|\+628)[1-9]\d{6,10}$/.test(phone)) {
        return "Masukkan nomor WhatsApp Indonesia yang valid.";
      }

      return "";
    }

    case "email":
      if (!value) return "Email wajib diisi.";
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
        return "Format email tidak valid.";
      }
      return "";

    case "companySelection":
      if (!value) return "Silakan pilih perusahaan.";
      return "";

    case "companyNameOther":
      if (data.get("companySelection") === "Lainnya" && !value) {
        return "Nama perusahaan wajib diisi.";
      }
      return "";

    case "position":
      if (!value) return "Posisi atau jabatan wajib diisi.";
      return "";

    case "password":
      if (!value) return "Password wajib diisi.";
      if (value.length < 8) {
        return "Password minimal 8 karakter.";
      }
      return "";

    case "confirmPassword":
      if (!value) return "Konfirmasi password wajib diisi.";
      if (value !== String(data.get("password") ?? "")) {
        return "Konfirmasi password tidak sama.";
      }
      return "";

    default:
      return "";
  }
}

export default function RegisterPage() {
  // TANGGAL HARI INI
  const [todayDate, setTodayDate] = useState("");

  // DATA WILAYAH
  const [provinces, setProvinces] = useState<Region[]>([]);
  const [regencies, setRegencies] = useState<Region[]>([]);
  const [districts, setDistricts] = useState<Region[]>([]);
  const [villages, setVillages] = useState<Region[]>([]);

  const [provinceId, setProvinceId] = useState("");
  const [regencyId, setRegencyId] = useState("");
  const [districtId, setDistrictId] = useState("");
  const [villageId, setVillageId] = useState("");

  const [loadingProvinces, setLoadingProvinces] = useState(true);
  const [loadingRegencies, setLoadingRegencies] = useState(false);
  const [loadingDistricts, setLoadingDistricts] = useState(false);
  const [loadingVillages, setLoadingVillages] = useState(false);

  const [regionError, setRegionError] = useState("");

  // DATA PERUSAHAAN
  const [companySelection, setCompanySelection] = useState("");

  // STATUS FORM
  const [errors, setErrors] = useState<FormErrors>({});
  const [submitMessage, setSubmitMessage] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [verificationUrl, setVerificationUrl] = useState("");

  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);

  // TANGGAL DIHITUNG SETELAH KOMPONEN TAMPIL DI BROWSER
  useEffect(() => {
    setTodayDate(getTodayDate());
  }, []);

  // LOAD PROVINSI
  useEffect(() => {
    const controller = new AbortController();

    async function loadProvinces() {
      try {
        setLoadingProvinces(true);
        setRegionError("");

        const data = await fetchRegions(
          "provinces",
          controller.signal,
        );

        setProvinces(data);
      } catch {
        if (!controller.signal.aborted) {
          setRegionError(
            "Data provinsi gagal dimuat. Silakan coba kembali.",
          );
        }
      } finally {
        if (!controller.signal.aborted) {
          setLoadingProvinces(false);
        }
      }
    }

    loadProvinces();

    return () => controller.abort();
  }, []);

  // LOAD KABUPATEN/KOTA
  useEffect(() => {
    if (!provinceId) return;

    const controller = new AbortController();

    async function loadRegencies() {
      try {
        setLoadingRegencies(true);
        setRegionError("");

        const data = await fetchRegions(
          `regencies/${provinceId}`,
          controller.signal,
        );

        setRegencies(data);
      } catch {
        if (!controller.signal.aborted) {
          setRegionError("Data kabupaten/kota gagal dimuat.");
        }
      } finally {
        if (!controller.signal.aborted) {
          setLoadingRegencies(false);
        }
      }
    }

    loadRegencies();

    return () => controller.abort();
  }, [provinceId]);

  // LOAD KECAMATAN
  useEffect(() => {
    if (!regencyId) return;

    const controller = new AbortController();

    async function loadDistricts() {
      try {
        setLoadingDistricts(true);
        setRegionError("");

        const data = await fetchRegions(
          `districts/${regencyId}`,
          controller.signal,
        );

        setDistricts(data);
      } catch {
        if (!controller.signal.aborted) {
          setRegionError("Data kecamatan gagal dimuat.");
        }
      } finally {
        if (!controller.signal.aborted) {
          setLoadingDistricts(false);
        }
      }
    }

    loadDistricts();

    return () => controller.abort();
  }, [regencyId]);

  // LOAD KELURAHAN/DESA
  useEffect(() => {
    if (!districtId) return;

    const controller = new AbortController();

    async function loadVillages() {
      try {
        setLoadingVillages(true);
        setRegionError("");

        const data = await fetchRegions(
          `villages/${districtId}`,
          controller.signal,
        );

        setVillages(data);
      } catch {
        if (!controller.signal.aborted) {
          setRegionError("Data kelurahan/desa gagal dimuat.");
        }
      } finally {
        if (!controller.signal.aborted) {
          setLoadingVillages(false);
        }
      }
    }

    loadVillages();

    return () => controller.abort();
  }, [districtId]);

  function clearMessage() {
    setSubmitMessage("");
    setVerificationUrl("");
  }

  function handleFieldBlur(
    event: FocusEvent<
      HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement
    >,
  ) {
    const form = event.currentTarget.form;
    if (!form) return;

    const name = event.currentTarget.name;
    const error = validateField(name, form);

    setErrors((previous) => ({
      ...previous,
      [name]: error,
    }));

    if (name === "password") {
      const confirmPassword = form.elements.namedItem(
        "confirmPassword",
      ) as HTMLInputElement | null;

      if (confirmPassword?.value) {
        setErrors((previous) => ({
          ...previous,
          confirmPassword: validateField("confirmPassword", form),
        }));
      }
    }

    clearMessage();
  }

  function handleProvinceChange(value: string) {
    setProvinceId(value);
    setRegencyId("");
    setDistrictId("");
    setVillageId("");

    setRegencies([]);
    setDistricts([]);
    setVillages([]);

    setErrors((previous) => ({
      ...previous,
      provinceId: "",
      regencyId: "",
      districtId: "",
      villageId: "",
    }));

    clearMessage();
  }

  function handleRegencyChange(value: string) {
    setRegencyId(value);
    setDistrictId("");
    setVillageId("");

    setDistricts([]);
    setVillages([]);

    setErrors((previous) => ({
      ...previous,
      regencyId: "",
      districtId: "",
      villageId: "",
    }));

    clearMessage();
  }

  function handleDistrictChange(value: string) {
    setDistrictId(value);
    setVillageId("");
    setVillages([]);

    setErrors((previous) => ({
      ...previous,
      districtId: "",
      villageId: "",
    }));

    clearMessage();
  }

  function handleVillageChange(value: string) {
    setVillageId(value);

    setErrors((previous) => ({
      ...previous,
      villageId: "",
    }));

    clearMessage();
  }

  function handleCompanyChange(value: string) {
    setCompanySelection(value);

    setErrors((previous) => ({
      ...previous,
      companySelection: "",
      companyNameOther: "",
    }));

    clearMessage();
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    const form = event.currentTarget;

    const fields = [
      "fullName",
      "nik",
      "birthPlace",
      "birthDate",
      "gender",
      "nationality",
      "address",
      "provinceId",
      "regencyId",
      "districtId",
      "villageId",
      "phone",
      "email",
      "companySelection",
      "companyNameOther",
      "position",
      "password",
      "confirmPassword",
    ];

    const nextErrors: FormErrors = {};

    fields.forEach((field) => {
      const error = validateField(field, form);

      if (error) {
        nextErrors[field] = error;
      }
    });

    setErrors(nextErrors);
    setSubmitMessage("");
    setVerificationUrl("");

    if (Object.keys(nextErrors).length > 0) {
      const firstInvalidField = form.querySelector<HTMLElement>(
        '[aria-invalid="true"]',
      );

      firstInvalidField?.focus();
      return;
    }

    const formData = new FormData(form);

    const province = provinces.find(
      (item) => item.id === provinceId,
    );

    const regency = regencies.find(
      (item) => item.id === regencyId,
    );

    const district = districts.find(
      (item) => item.id === districtId,
    );

    const village = villages.find(
      (item) => item.id === villageId,
    );

    if (!province || !regency || !district || !village) {
      setSubmitMessage(
        "Data wilayah tidak lengkap. Silakan pilih kembali.",
      );
      return;
    }

    const selectedCompany = String(
      formData.get("companySelection") ?? "",
    );

    const companyName =
      selectedCompany === "Lainnya"
        ? String(formData.get("companyNameOther") ?? "").trim()
        : selectedCompany;

    const payload = {
      fullName: String(formData.get("fullName") ?? "").trim(),
      nik: String(formData.get("nik") ?? "").trim(),
      birthPlace: String(formData.get("birthPlace") ?? "").trim(),
      birthDate: String(formData.get("birthDate") ?? ""),
      gender: String(formData.get("gender") ?? ""),
      nationality: String(formData.get("nationality") ?? "").trim(),
      address: String(formData.get("address") ?? "").trim(),

      provinceId: province.id,
      provinceName: province.name,
      regencyId: regency.id,
      regencyName: regency.name,
      districtId: district.id,
      districtName: district.name,
      villageId: village.id,
      villageName: village.name,

      phone: String(formData.get("phone") ?? "").trim(),
      email: String(formData.get("email") ?? "").trim(),

      companyName,
      position: String(formData.get("position") ?? "").trim(),

      password: String(formData.get("password") ?? ""),
    };

    try {
      setIsSubmitting(true);

      const response = await fetch("/api/register", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify(payload),
      });

      const result = await response.json();

      if (!response.ok || !result.success) {
        setSubmitMessage(
          result.message || "Pendaftaran gagal. Silakan coba kembali.",
        );
        return;
      }

      setSubmitMessage(
        result.message || "Pendaftaran berhasil. Silakan verifikasi email.",
      );

      setVerificationUrl(result.data?.verificationUrl || "");

      form.reset();

      setProvinceId("");
      setRegencyId("");
      setDistrictId("");
      setVillageId("");

      setRegencies([]);
      setDistricts([]);
      setVillages([]);

      setCompanySelection("");
      setErrors({});
    } catch {
      setSubmitMessage(
        "Tidak dapat menghubungi server. Silakan periksa koneksi dan coba kembali.",
      );
    } finally {
      setIsSubmitting(false);
    }
  }

  const isLoadingRegions =
    loadingProvinces ||
    loadingRegencies ||
    loadingDistricts ||
    loadingVillages;

  return (
    <>
      <PatientHeader />

      <main className="min-h-screen bg-[#F4F8FC] px-4 py-8 sm:px-6 sm:py-12">
        <div className="mx-auto max-w-3xl">

          {/* HEADER */}
          <div className="mb-8 overflow-hidden rounded-2xl bg-gradient-to-r from-[#123B70] to-[#1C5488] px-6 py-8 text-white shadow-sm sm:px-9 sm:py-9">
            <p className="text-xs font-bold tracking-[0.2em] text-[#83D8D4]">
              MEIDAC PATIENT PORTAL
            </p>

            <h1 className="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">
              Registrasi Pasien
            </h1>

            <p className="mt-3 max-w-2xl text-sm leading-7 text-blue-100">
              Lengkapi data diri Anda untuk membuat akun MEIDAC
              Patient Portal Klinik Sagraha Husada. Pastikan
              informasi yang dimasukkan sesuai dengan identitas Anda.
            </p>

            <div className="mt-6 h-1 w-16 rounded-full bg-[#35C2B5]" />
          </div>

          <Link
            href="/"
            className="mb-6 inline-flex items-center gap-2 text-sm font-medium text-[#2878B9] transition hover:text-[#123B70]"
          >
            <ArrowLeft size={17} />
            Kembali ke Beranda
          </Link>

          <form
            onSubmit={handleSubmit}
            onChange={clearMessage}
            noValidate
            className="space-y-6"
          >
            {/* 01 IDENTITAS PASIEN */}
            <section className="rounded-2xl border border-[#E1EAF3] bg-white p-5 shadow-sm sm:p-8">
              <SectionHeader
                icon={<UserRound size={23} />}
                title="Identitas Pasien"
                description="Data diri sesuai identitas resmi"
              />

              <div className="space-y-5">
                <FormField
                  id="fullName"
                  label="Nama Lengkap Sesuai KTP"
                  error={errors.fullName}
                >
                  <input
                    id="fullName"
                    name="fullName"
                    required
                    autoComplete="name"
                    placeholder="Masukkan nama lengkap"
                    onBlur={handleFieldBlur}
                    aria-invalid={!!errors.fullName}
                    className={getFieldClass(errors.fullName)}
                  />
                </FormField>

                <FormField
                  id="nik"
                  label="Nomor Induk Kependudukan (NIK)"
                  error={errors.nik}
                >
                  <input
                    id="nik"
                    name="nik"
                    required
                    inputMode="numeric"
                    maxLength={16}
                    placeholder="Masukkan 16 digit NIK"
                    onChange={(event) => {
                      event.target.value = event.target.value
                        .replace(/\D/g, "")
                        .slice(0, 16);
                      clearMessage();
                    }}
                    onBlur={handleFieldBlur}
                    aria-invalid={!!errors.nik}
                    className={getFieldClass(errors.nik)}
                  />
                </FormField>

                <div className="grid gap-5 sm:grid-cols-2">
                  <FormField
                    id="birthPlace"
                    label="Tempat Lahir"
                    error={errors.birthPlace}
                  >
                    <input
                      id="birthPlace"
                      name="birthPlace"
                      required
                      placeholder="Kota kelahiran"
                      onBlur={handleFieldBlur}
                      aria-invalid={!!errors.birthPlace}
                      className={getFieldClass(errors.birthPlace)}
                    />
                  </FormField>

                  <FormField
                    id="birthDate"
                    label="Tanggal Lahir"
                    error={errors.birthDate}
                  >
                    <input
                      id="birthDate"
                      name="birthDate"
                      type="date"
                      required
                      max={todayDate || undefined}
                      onBlur={handleFieldBlur}
                      aria-invalid={!!errors.birthDate}
                      className={getFieldClass(errors.birthDate)}
                    />
                  </FormField>
                </div>

                <FormField
                  id="gender"
                  label="Jenis Kelamin"
                  error={errors.gender}
                >
                  <div
                    id="gender"
                    className="flex flex-wrap gap-6"
                    aria-invalid={!!errors.gender}
                  >
                    <label className="flex items-center gap-2 text-sm text-slate-600">
                      <input
                        type="radio"
                        name="gender"
                        value="L"
                        required
                        className="accent-[#2878B9]"
                      />
                      Laki-laki
                    </label>

                    <label className="flex items-center gap-2 text-sm text-slate-600">
                      <input
                        type="radio"
                        name="gender"
                        value="P"
                        className="accent-[#2878B9]"
                      />
                      Perempuan
                    </label>
                  </div>
                </FormField>

                <FormField
                  id="nationality"
                  label="Kewarganegaraan"
                  error={errors.nationality}
                >
                  <div className="relative">
                    <Globe
                      size={18}
                      className="absolute left-4 top-1/2 -translate-y-1/2 text-[#8CA3C2]"
                    />
                    <input
                      id="nationality"
                      name="nationality"
                      required
                      defaultValue="Indonesia"
                      placeholder="Contoh: Indonesia"
                      onBlur={handleFieldBlur}
                      aria-invalid={!!errors.nationality}
                      className={`${getFieldClass(errors.nationality)} pl-11`}
                    />
                  </div>
                </FormField>

                <FormField
                  id="address"
                  label="Alamat Lengkap"
                  error={errors.address}
                >
                  <textarea
                    id="address"
                    name="address"
                    required
                    rows={3}
                    placeholder="Nama jalan, nomor rumah, RT/RW, dan detail alamat"
                    onBlur={handleFieldBlur}
                    aria-invalid={!!errors.address}
                    className={getFieldClass(errors.address)}
                  />
                </FormField>
              </div>
            </section>

            {/* 02 WILAYAH DOMISILI */}
            <section className="rounded-2xl border border-[#E1EAF3] bg-white p-5 shadow-sm sm:p-8">
              <SectionHeader
                icon={<MapPin size={23} />}
                title="Wilayah Domisili"
                description="Pilih wilayah sesuai alamat tempat tinggal"
              />

              <div className="space-y-5">
                <FormField
                  id="provinceId"
                  label="Provinsi"
                  error={errors.provinceId}
                >
                  <select
                    id="provinceId"
                    name="provinceId"
                    value={provinceId}
                    onChange={(event) =>
                      handleProvinceChange(event.target.value)
                    }
                    onBlur={handleFieldBlur}
                    required
                    disabled={loadingProvinces}
                    aria-invalid={!!errors.provinceId}
                    className={getSelectClass(errors.provinceId)}
                  >
                    <option value="">
                      {loadingProvinces
                        ? "Memuat provinsi..."
                        : "Pilih provinsi"}
                    </option>

                    {provinces.map((item) => (
                      <option key={item.id} value={item.id}>
                        {item.name}
                      </option>
                    ))}
                  </select>
                </FormField>

                <FormField
                  id="regencyId"
                  label="Kabupaten/Kota"
                  error={errors.regencyId}
                >
                  <select
                    id="regencyId"
                    name="regencyId"
                    value={regencyId}
                    onChange={(event) =>
                      handleRegencyChange(event.target.value)
                    }
                    onBlur={handleFieldBlur}
                    required
                    disabled={!provinceId || loadingRegencies}
                    aria-invalid={!!errors.regencyId}
                    className={getSelectClass(errors.regencyId)}
                  >
                    <option value="">
                      {loadingRegencies
                        ? "Memuat kabupaten/kota..."
                        : "Pilih kabupaten/kota"}
                    </option>

                    {regencies.map((item) => (
                      <option key={item.id} value={item.id}>
                        {item.name}
                      </option>
                    ))}
                  </select>
                </FormField>

                <FormField
                  id="districtId"
                  label="Kecamatan"
                  error={errors.districtId}
                >
                  <select
                    id="districtId"
                    name="districtId"
                    value={districtId}
                    onChange={(event) =>
                      handleDistrictChange(event.target.value)
                    }
                    onBlur={handleFieldBlur}
                    required
                    disabled={!regencyId || loadingDistricts}
                    aria-invalid={!!errors.districtId}
                    className={getSelectClass(errors.districtId)}
                  >
                    <option value="">
                      {loadingDistricts
                        ? "Memuat kecamatan..."
                        : "Pilih kecamatan"}
                    </option>

                    {districts.map((item) => (
                      <option key={item.id} value={item.id}>
                        {item.name}
                      </option>
                    ))}
                  </select>
                </FormField>

                <FormField
                  id="villageId"
                  label="Kelurahan/Desa"
                  error={errors.villageId}
                >
                  <select
                    id="villageId"
                    name="villageId"
                    value={villageId}
                    onChange={(event) =>
                      handleVillageChange(event.target.value)
                    }
                    onBlur={handleFieldBlur}
                    required
                    disabled={!districtId || loadingVillages}
                    aria-invalid={!!errors.villageId}
                    className={getSelectClass(errors.villageId)}
                  >
                    <option value="">
                      {loadingVillages
                        ? "Memuat kelurahan/desa..."
                        : "Pilih kelurahan/desa"}
                    </option>

                    {villages.map((item) => (
                      <option key={item.id} value={item.id}>
                        {item.name}
                      </option>
                    ))}
                  </select>
                </FormField>

                {regionError && (
                  <div className="rounded-xl bg-red-50 p-3 text-sm text-red-700">
                    {regionError}
                  </div>
                )}

                {isLoadingRegions && (
                  <p className="flex items-center gap-2 text-xs text-slate-400">
                    <LoaderCircle
                      size={14}
                      className="animate-spin"
                    />
                    Sedang memuat data wilayah...
                  </p>
                )}
              </div>
            </section>

            {/* 03 INFORMASI KONTAK */}
            <section className="rounded-2xl border border-[#E1EAF3] bg-white p-5 shadow-sm sm:p-8">
              <SectionHeader
                icon={<Phone size={23} />}
                title="Informasi Kontak"
                description="Informasi untuk komunikasi dan administrasi"
              />

              <div className="space-y-5">
                <FormField
                  id="phone"
                  label="Nomor Telepon / WhatsApp"
                  error={errors.phone}
                >
                  <div className="relative">
                    <Phone
                      size={18}
                      className="absolute left-4 top-1/2 -translate-y-1/2 text-[#8CA3C2]"
                    />
                    <input
                      id="phone"
                      name="phone"
                      type="tel"
                      required
                      autoComplete="tel"
                      inputMode="tel"
                      placeholder="Contoh: 081234567890"
                      onBlur={handleFieldBlur}
                      aria-invalid={!!errors.phone}
                      className={`${getFieldClass(errors.phone)} pl-11`}
                    />
                  </div>
                </FormField>

                <FormField
                  id="email"
                  label="Email"
                  error={errors.email}
                >
                  <div className="relative">
                    <Mail
                      size={18}
                      className="absolute left-4 top-1/2 -translate-y-1/2 text-[#8CA3C2]"
                    />
                    <input
                      id="email"
                      name="email"
                      type="email"
                      required
                      autoComplete="email"
                      placeholder="nama@email.com"
                      onBlur={handleFieldBlur}
                      aria-invalid={!!errors.email}
                      className={`${getFieldClass(errors.email)} pl-11`}
                    />
                  </div>
                </FormField>
              </div>
            </section>

            {/* 04 INFORMASI PERUSAHAAN */}
            <section className="rounded-2xl border border-[#E1EAF3] bg-white p-5 shadow-sm sm:p-8">
              <SectionHeader
                icon={<BriefcaseBusiness size={23} />}
                title="Informasi Perusahaan"
                description="Informasi perusahaan tempat Anda bekerja"
              />

              <div className="space-y-5">
                <FormField
                  id="companySelection"
                  label="Perusahaan"
                  error={
                    errors.companySelection ||
                    errors.companyNameOther
                  }
                >
                  <div className="relative">
                    <Building2
                      size={18}
                      className="absolute left-4 top-1/2 -translate-y-1/2 text-[#8CA3C2]"
                    />

                    <select
                      id="companySelection"
                      name="companySelection"
                      required
                      value={companySelection}
                      onChange={(event) =>
                        handleCompanyChange(event.target.value)
                      }
                      onBlur={handleFieldBlur}
                      aria-invalid={
                        !!errors.companySelection ||
                        !!errors.companyNameOther
                      }
                      className={`${getSelectClass(
                        errors.companySelection ||
                          errors.companyNameOther,
                      )} pl-11`}
                    >
                      <option value="">Pilih perusahaan</option>
                      <option value="PT.A">PT.A</option>
                      <option value="PT.B">PT.B</option>
                      <option value="PT.C">PT.C</option>
                      <option value="Lainnya">
                        Lainnya (Non-MOU)
                      </option>
                    </select>
                  </div>

                  {companySelection === "Lainnya" && (
                    <div className="mt-3 space-y-2">
                      <input
                        id="companyNameOther"
                        name="companyNameOther"
                        required
                        placeholder="Tuliskan nama perusahaan"
                        onBlur={handleFieldBlur}
                        aria-invalid={!!errors.companyNameOther}
                        className={getFieldClass(
                          errors.companyNameOther,
                        )}
                      />

                      <p className="text-xs leading-5 text-slate-500">
                        Pilih ini jika perusahaan Anda belum memiliki
                        kerja sama (MOU) dengan Klinik Sagraha Husada.
                      </p>
                    </div>
                  )}
                </FormField>

                <FormField
                  id="position"
                  label="Posisi / Jabatan"
                  error={errors.position}
                >
                  <input
                    id="position"
                    name="position"
                    required
                    placeholder="Contoh: Operator, Supervisor, Staff"
                    onBlur={handleFieldBlur}
                    aria-invalid={!!errors.position}
                    className={getFieldClass(errors.position)}
                  />
                </FormField>
              </div>
            </section>

            {/* 05 INFORMASI AKUN */}
            <section className="rounded-2xl border border-[#E1EAF3] bg-white p-5 shadow-sm sm:p-8">
              <SectionHeader
                icon={<LockKeyhole size={23} />}
                title="Informasi Akun"
                description="Buat password untuk akun MEIDAC"
              />

              <div className="space-y-5">
                <FormField
                  id="password"
                  label="Password"
                  error={errors.password}
                >
                  <div className="relative">
                    <input
                      id="password"
                      name="password"
                      type={showPassword ? "text" : "password"}
                      required
                      minLength={8}
                      autoComplete="new-password"
                      placeholder="Minimal 8 karakter"
                      onBlur={handleFieldBlur}
                      aria-invalid={!!errors.password}
                      className={`${getFieldClass(errors.password)} pr-12`}
                    />

                    <button
                      type="button"
                      onClick={() =>
                        setShowPassword(!showPassword)
                      }
                      aria-label={
                        showPassword
                          ? "Sembunyikan password"
                          : "Tampilkan password"
                      }
                      className="absolute right-4 top-1/2 -translate-y-1/2 text-[#8CA3C2] hover:text-[#2878B9]"
                    >
                      {showPassword ? (
                        <EyeOff size={19} />
                      ) : (
                        <Eye size={19} />
                      )}
                    </button>
                  </div>
                </FormField>

                <FormField
                  id="confirmPassword"
                  label="Konfirmasi Password"
                  error={errors.confirmPassword}
                >
                  <div className="relative">
                    <input
                      id="confirmPassword"
                      name="confirmPassword"
                      type={
                        showConfirmPassword ? "text" : "password"
                      }
                      required
                      minLength={8}
                      autoComplete="new-password"
                      placeholder="Masukkan ulang password"
                      onBlur={handleFieldBlur}
                      aria-invalid={!!errors.confirmPassword}
                      className={`${getFieldClass(
                        errors.confirmPassword,
                      )} pr-12`}
                    />

                    <button
                      type="button"
                      onClick={() =>
                        setShowConfirmPassword(!showConfirmPassword)
                      }
                      aria-label={
                        showConfirmPassword
                          ? "Sembunyikan password"
                          : "Tampilkan password"
                      }
                      className="absolute right-4 top-1/2 -translate-y-1/2 text-[#8CA3C2] hover:text-[#2878B9]"
                    >
                      {showConfirmPassword ? (
                        <EyeOff size={19} />
                      ) : (
                        <Eye size={19} />
                      )}
                    </button>
                  </div>
                </FormField>

                <p className="text-xs leading-5 text-slate-500">
                  Gunakan password minimal 8 karakter. Jangan
                  membagikan password kepada orang lain.
                </p>
              </div>
            </section>

            {/* PESAN HASIL PENDAFTARAN */}
            {submitMessage && (
              <div
                role="status"
                className="rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm leading-6 text-blue-800"
              >
                <p>{submitMessage}</p>

                {verificationUrl && (
                  <a
                    href={verificationUrl}
                    className="mt-3 inline-block font-semibold text-[#2878B9] underline"
                  >
                    Verifikasi Email (Pengujian)
                  </a>
                )}
              </div>
            )}

            {/* TOMBOL DAFTAR */}
            <div className="space-y-5">
              <button
                type="submit"
                disabled={isSubmitting}
                className="flex w-full items-center justify-center gap-2 rounded-xl bg-[#2878B9] px-6 py-4 text-sm font-semibold text-white shadow-md shadow-[#123B70]/10 transition hover:bg-[#21669F] disabled:cursor-not-allowed disabled:opacity-60"
              >
                {isSubmitting && (
                  <LoaderCircle
                    size={18}
                    className="animate-spin"
                  />
                )}

                {isSubmitting
                  ? "Sedang Memproses..."
                  : "Daftar Sekarang"}
              </button>

              <p className="text-center text-sm text-slate-500">
                Sudah memiliki akun?{" "}
                <Link
                  href="/login"
                  className="font-semibold text-[#2878B9] hover:underline"
                >
                  Masuk
                </Link>
              </p>
            </div>
          </form>

          <p className="mt-8 text-center text-xs leading-6 text-slate-400">
            Klinik Sagraha Husada · MEIDAC Patient Portal
          </p>
        </div>
      </main>
    </>
  );
}
