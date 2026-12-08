/**
 * Peta role klinik dari dokumen "role persiapan" (Excel).
 * Sudah punya tampilan: Front Office, Poli MCU, Poli Umum, Finance Klinik, dan unit penunjang (satu akun per unit:
 * NURSE/DOCTOR dengan unitCode). Super User menggantikan Admin Klinik.
 */
export type RoleUnit = {
    unit: string;
    status: 'Tersedia' | 'Tahap berikutnya';
    backendRoles: string[];
    subRoles: [string, string][];
};

export const staffRoleMap: RoleUnit[] = [
    {
        unit: 'Super User',
        status: 'Tersedia',
        backendRoles: ['SUPER_ADMIN', 'MANAGEMENT'],
        subRoles: [['Akses penuh', 'Semua menu Front Office, Poli MCU, Finance, dan data master (pasien, perusahaan, paket MCU, item pemeriksaan).']],
    },
    {
        unit: 'Front Office',
        status: 'Tersedia',
        backendRoles: ['REGISTRATION'],
        subRoles: [
            ['Registrasi Peserta MCU', 'Input identitas karyawan, NIK/NRP, nama perusahaan/kontraktor, jabatan, & area kerja (surface/underground).'],
            ['Penentuan Paket MCU', 'Memilih jenis MCU (Pre-Employment, Annual, Special/Specific) & paket sesuai level risiko jabatan.'],
            ['Nomor Antrian & Routing', 'Cetak nomor antrian & checklist stasiun pemeriksaan wajib bagi peserta MCU.'],
            ['Billing Perusahaan (lihat)', 'Melihat rekap tagihan perusahaan. Penerbitan invoice & pelunasan dilakukan Finance.'],
            ['Billing Pasien', 'Pembayaran langsung pasien MCU perorangan & Pelayanan Umum di kasir, lengkap dengan kwitansi.'],
        ],
    },
    {
        unit: 'Finance Klinik',
        status: 'Tersedia',
        backendRoles: ['FINANCE'],
        subRoles: [
            ['Billing Perusahaan', 'Menerbitkan corporate invoice & mencatat pelunasan dari perusahaan/kontraktor.'],
            ['Billing Pasien', 'Menerima pembayaran pasien di kasir & mencetak kwitansi (bersama Front Office).'],
            ['Piutang Perusahaan', 'Memantau invoice belum lunas per perusahaan & umur piutang (0–30, 31–60, 61–90, > 90 hari).'],
            ['Laporan Pendapatan', 'Rekap pemasukan bulanan per layanan, cara bayar, perusahaan, & per hari; unduh CSV untuk Excel.'],
            ['Harga & Tarif', 'Mengubah harga paket MCU, harga kontrak perusahaan, treadmill, & tarif konsultasi, dengan riwayat siapa yang mengubah.'],
        ],
    },
    {
        unit: 'Poli MCU (Koordinator & Dokter Okupasi)',
        status: 'Tersedia',
        backendRoles: ['DOCTOR · POLI_MCU', 'DOCTOR (tanpa unit)'],
        subRoles: [
            ['Triage & Antropometri', 'Input tinggi/berat badan, IMT, lingkar perut, tekanan darah, & visus dasar.'],
            ['Anamnesa Okupasi', 'Riwayat paparan kerja (debu, bising, bahan kimia), riwayat kecelakaan kerja, & kebiasaan (merokok/alkohol).'],
            ['Pemeriksaan Fisik', 'Pemeriksaan fisik menyeluruh (head-to-toe) & muskuloskeletal.'],
            ['Monitoring Stasiun', 'Memantau status penyelesaian peserta di tiap unit (Lab, Rontgen, Spiro, Audio, EKG/Treadmill).'],
            ['Resume & Fit to Work', 'Menggabungkan seluruh hasil, menetapkan Fit / Fit with Note / Temporary Unfit / Unfit, & cetak sertifikat MCU.'],
        ],
    },
    {
        unit: 'Poli Umum',
        status: 'Tersedia',
        backendRoles: ['DOCTOR · POLI_UMUM', 'DOCTOR · POLI_MCU'],
        subRoles: [
            ['Pemeriksaan Pelayanan Umum', 'Anamnesis, pemeriksaan fisik, diagnosis, tindakan & resep untuk pasien Pelayanan Umum (antrean U-). Dikerjakan dokter yang sama dengan Poli MCU.'],
            ['Penanganan Temuan Akut', 'Menangani peserta MCU yang mengalami keluhan akut saat pemeriksaan.'],
            ['Terapi & Rujukan', 'E-resep pengobatan awal sebelum peserta melanjutkan stasiun MCU berikutnya.'],
        ],
    },
    {
        unit: 'Visus & Poli Mata',
        status: 'Tersedia',
        backendRoles: ['NURSE · MTA'],
        subRoles: [
            ['Nakes Visus', 'Visus jauh/dekat (dengan & tanpa koreksi), tes buta warna (Ishihara), lapang pandang, & rekomendasi kacamata. Hasil langsung masuk ke Poli MCU.'],
        ],
    },
    {
        unit: 'Laboratorium',
        status: 'Tersedia',
        backendRoles: ['NURSE · LAB', 'DOCTOR · LAB'],
        subRoles: [
            ['Nakes Laboratorium', 'Mengisi hasil tiap item lab sesuai paket (penanda tinggi/rendah otomatis dari nilai rujukan), narkoba & malaria Negatif/Positif, lampiran PDF opsional.'],
            ['Dokter Patologi Klinik', 'Validasi hasil lab & flag nilai kritis.'],
        ],
    },
    {
        unit: 'Radiologi',
        status: 'Tersedia',
        backendRoles: ['NURSE · RAD', 'DOCTOR · RAD'],
        subRoles: [
            ['Nakes Radiologi', 'Upload foto rontgen toraks & lumbosakral.'],
            ['Dokter Radiologi', 'Ekspertise, termasuk penyakit paru akibat kerja (pneumokoniosis/silikosis).'],
        ],
    },
    {
        unit: 'Spirometri',
        status: 'Tersedia',
        backendRoles: ['NURSE · SPR', 'DOCTOR · SPR'],
        subRoles: [
            ['Nakes Spirometri', 'Upload grafik & input FVC, FEV1 (rasio FEV1/FVC dihitung otomatis).'],
            ['Dokter Pembaca Spirometri', 'Kesimpulan fungsi paru (normal, restriktif, obstruktif, campuran).'],
        ],
    },
    {
        unit: 'Audiometri',
        status: 'Tersedia',
        backendRoles: ['NURSE · AUD', 'DOCTOR · AUD'],
        subRoles: [
            ['Nakes Audiometri', 'Upload audiogram & ambang dengar 500–8000 Hz telinga kanan/kiri.'],
            ['Dokter Pembaca Audiometri', 'Hasil baca & deteksi dini NIHL.'],
        ],
    },
    {
        unit: 'EKG',
        status: 'Tersedia',
        backendRoles: ['NURSE · EKG', 'DOCTOR · EKG'],
        subRoles: [
            ['Nakes EKG', 'Upload grafik EKG 12-lead.'],
            ['Dokter Pembaca EKG', 'Interpretasi irama jantung.'],
        ],
    },
    {
        unit: 'Treadmill',
        status: 'Tersedia',
        backendRoles: ['NURSE · TRD', 'DOCTOR · TRD'],
        subRoles: [
            ['Nakes Treadmill', 'Upload laporan PDF, protokol, durasi, denyut jantung maksimal, & METs.'],
            ['Dokter Pembaca Treadmill', 'Hasil baca (negatif/positif iskemia/tidak konklusif).'],
        ],
    },
    {
        unit: 'Poli THT, Jantung, Penyakit Dalam, Gigi (Kontrol Lanjutan)',
        status: 'Tahap berikutnya',
        backendRoles: [],
        subRoles: [
            ['Perawat poli', 'Anamnesa, tanda vital, & persiapan pemeriksaan penunjang.'],
            ['Dokter spesialis', 'Evaluasi temuan MCU, tata laksana, e-resep, & surat layak kerja.'],
        ],
    },
];
