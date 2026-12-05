/**
 * Peta role klinik dari dokumen "role persiapan" (Excel).
 * Tahap ini yang sudah punya tampilan: Front Office dan Poli MCU. Super User menggantikan Admin Klinik.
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
        subRoles: [['Akses penuh', 'Semua menu Front Office, Poli MCU, dan data master (pasien, perusahaan, paket MCU, item pemeriksaan).']],
    },
    {
        unit: 'Front Office',
        status: 'Tersedia',
        backendRoles: ['REGISTRATION', 'FINANCE'],
        subRoles: [
            ['Registrasi Peserta MCU', 'Input identitas karyawan, NIK/NRP, nama perusahaan/kontraktor, jabatan, & area kerja (surface/underground).'],
            ['Penentuan Paket MCU', 'Memilih jenis MCU (Pre-Employment, Annual, Special/Specific) & paket sesuai level risiko jabatan.'],
            ['Nomor Antrian & Routing', 'Cetak nomor antrian & checklist stasiun pemeriksaan wajib bagi peserta MCU.'],
            ['Billing Perusahaan', 'Rekap tagihan berbasis corporate invoice (penagihan massal ke perusahaan/kontraktor).'],
        ],
    },
    {
        unit: 'Poli MCU (Koordinator & Dokter Okupasi)',
        status: 'Tersedia',
        backendRoles: ['DOCTOR'],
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
        backendRoles: ['DOCTOR'],
        subRoles: [
            ['Pemeriksaan Pelayanan Umum', 'Anamnesis, pemeriksaan fisik, diagnosis, tindakan & resep untuk pasien Pelayanan Umum (antrean U-). Dikerjakan dokter yang sama dengan Poli MCU.'],
            ['Penanganan Temuan Akut', 'Menangani peserta MCU yang mengalami keluhan akut saat pemeriksaan.'],
            ['Terapi & Rujukan', 'E-resep pengobatan awal sebelum peserta melanjutkan stasiun MCU berikutnya.'],
        ],
    },
    {
        unit: 'Poli Mata',
        status: 'Tahap berikutnya',
        backendRoles: [],
        subRoles: [
            ['Nakes / Refraksionis', 'Visus jauh/dekat, tes buta warna (Ishihara), & lapang pandang.'],
            ['Dokter Mata', 'Segmen anterior/posterior & rekomendasi kacamata safety.'],
        ],
    },
    {
        unit: 'Laboratorium',
        status: 'Tahap berikutnya',
        backendRoles: [],
        subRoles: [
            ['Analis / Nakes', 'Darah lengkap, urine rutin, kimia darah, & tes narkoba.'],
            ['Dokter Patologi', 'Validasi hasil lab & flag nilai kritis.'],
        ],
    },
    {
        unit: 'Radiologi',
        status: 'Tahap berikutnya',
        backendRoles: [],
        subRoles: [
            ['Nakes (Radiografer)', 'Upload rontgen toraks & lumbosacral.'],
            ['Dokter Radiologi', 'Ekspertise penyakit paru akibat kerja (pneumokoniosis/silikosis).'],
        ],
    },
    {
        unit: 'Spirometri',
        status: 'Tahap berikutnya',
        backendRoles: [],
        subRoles: [
            ['Nakes', 'Upload grafik & input FVC, FEV1, rasio FEV1/FVC.'],
            ['Dokter', 'Kesimpulan fungsi paru (normal, restriktif, obstruktif).'],
        ],
    },
    {
        unit: 'Audiometri',
        status: 'Tahap berikutnya',
        backendRoles: [],
        subRoles: [
            ['Nakes', 'Upload audiogram & ambang dengar 500–8000 Hz.'],
            ['Dokter', 'Hasil baca & deteksi dini NIHL.'],
        ],
    },
    {
        unit: 'EKG',
        status: 'Tahap berikutnya',
        backendRoles: [],
        subRoles: [
            ['Nakes', 'Upload grafik EKG 12-lead.'],
            ['Dokter', 'Interpretasi irama jantung.'],
        ],
    },
    {
        unit: 'Treadmill',
        status: 'Tahap berikutnya',
        backendRoles: [],
        subRoles: [
            ['Nakes', 'Upload laporan PDF & respon TD/nadi tiap tahap.'],
            ['Dokter Jantung', 'Hasil baca (iskemik/normal) & kelayakan beban kerja.'],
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
