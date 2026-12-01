import {
    Activity,
    ClipboardList,
    Ear,
    Eye,
    FileCheck,
    FlaskConical,
    Microscope,
    ScanLine,
    Stethoscope,
    TestTube,
    Wind,
} from 'lucide-react';

import type { ServiceCategory } from '@/types';

/** Kategori pemeriksaan pada halaman Medical Check Up (`/mcu`). */
export const mcuServices: ServiceCategory[] = [
    {
        title: 'Spirometri',
        description: 'Pemeriksaan fungsi paru-paru untuk menilai kapasitas dan aliran udara pernapasan.',
        icon: Wind,
        color: 'blue',
        services: ['Pengukuran kapasitas paru', 'Evaluasi fungsi pernapasan'],
    },
    {
        title: 'Audiometri',
        description: 'Pemeriksaan kemampuan pendengaran untuk mengetahui tingkat sensitivitas terhadap suara.',
        icon: Ear,
        color: 'turquoise',
        services: ['Pemeriksaan ambang pendengaran', 'Evaluasi fungsi pendengaran'],
    },
    {
        title: 'Pemeriksaan Jantung',
        description: 'Pemeriksaan untuk mengevaluasi aktivitas listrik dan respons jantung terhadap aktivitas fisik.',
        icon: Activity,
        color: 'blue',
        services: ['Elektrokardiografi (EKG)', 'Treadmill Test'],
    },
    {
        title: 'Radiologi',
        description: 'Pemeriksaan menggunakan teknologi pencitraan untuk membantu evaluasi kondisi organ tubuh.',
        icon: ScanLine,
        color: 'turquoise',
        services: ['X-Ray', 'Foto Rontgen Dada'],
    },
    {
        title: 'Pemeriksaan Laboratorium',
        description: 'Pemeriksaan sampel darah, urine, dan spesimen lainnya untuk mendukung evaluasi kondisi kesehatan.',
        icon: FlaskConical,
        color: 'blue',
        services: [
            'Hematologi',
            'Pemeriksaan gula darah',
            'Kolesterol dan lemak darah',
            'Fungsi hati dan ginjal',
            'Asam urat',
            'Pemeriksaan urine',
            'Pemeriksaan hormon',
            'Pemeriksaan laboratorium lainnya',
        ],
    },
    {
        title: 'Pemeriksaan Mata',
        description: 'Pemeriksaan fungsi penglihatan untuk mengetahui ketajaman dan kondisi penglihatan.',
        icon: Eye,
        color: 'turquoise',
        services: ['Pemeriksaan Visus', 'Pemeriksaan Buta Warna'],
    },
    {
        title: 'Pemeriksaan Fisik dan Tanda Vital',
        description: 'Pemeriksaan kondisi fisik dan parameter dasar kesehatan oleh tenaga medis.',
        icon: Stethoscope,
        color: 'blue',
        services: [
            'Pemeriksaan fisik oleh dokter',
            'Tekanan darah',
            'Denyut nadi',
            'Suhu tubuh',
            'Tinggi dan berat badan',
            'Pemeriksaan fisik lainnya',
        ],
    },
    {
        title: 'Pemeriksaan Narkoba dan Alkohol',
        description: 'Pemeriksaan untuk mendeteksi keberadaan zat tertentu dalam tubuh sesuai kebutuhan pemeriksaan.',
        icon: TestTube,
        color: 'turquoise',
        services: ['Pemeriksaan narkoba', 'Pemeriksaan alkohol', 'Pemeriksaan zat lainnya'],
    },
    {
        title: 'Pemeriksaan Tambahan Lainnya',
        description:
            'Berbagai pemeriksaan tambahan yang dapat disesuaikan dengan kebutuhan pasien dan persyaratan perusahaan.',
        icon: ClipboardList,
        color: 'blue',
        services: [
            'Pemeriksaan sesuai kebutuhan MCU',
            'Pemeriksaan berdasarkan persyaratan pekerjaan',
            'Pemeriksaan tambahan lainnya',
        ],
    },
];

/** Kategori layanan pada halaman Layanan Umum (`/layanan-umum`). */
export const generalServices: ServiceCategory[] = [
    {
        title: 'Konsultasi Dokter',
        description: 'Layanan konsultasi dan pemeriksaan kesehatan oleh tenaga medis sesuai kebutuhan pasien.',
        icon: Stethoscope,
        color: 'blue',
        services: [
            'Dokter Umum',
            'Dokter Spesialis Penyakit Dalam',
            'Dokter Spesialis Jantung',
            'Dokter Spesialis THT',
        ],
    },
    {
        title: 'Pemeriksaan Laboratorium',
        description:
            'Pemeriksaan sampel darah, urine, dan spesimen lainnya untuk mendukung evaluasi kondisi kesehatan.',
        icon: FlaskConical,
        color: 'turquoise',
        services: [
            'Hematologi dan pemeriksaan darah',
            'Pemeriksaan gula darah dan diabetes',
            'Pemeriksaan kolesterol dan lemak darah',
            'Pemeriksaan fungsi hati',
            'Pemeriksaan fungsi ginjal',
            'Pemeriksaan asam urat',
            'Pemeriksaan hormon dan tiroid',
            'Pemeriksaan penanda jantung',
            'Pemeriksaan kehamilan',
        ],
    },
    {
        title: 'Pemeriksaan Infeksi dan Penyakit',
        description: 'Pemeriksaan laboratorium untuk membantu mendeteksi berbagai penyakit infeksi.',
        icon: Microscope,
        color: 'blue',
        services: [
            'Pemeriksaan Hepatitis',
            'Pemeriksaan HIV',
            'Pemeriksaan Demam Berdarah Dengue',
            'Pemeriksaan Malaria',
            'Pemeriksaan Tuberkulosis (BTA)',
            'Pemeriksaan Demam Tifoid',
            'Pemeriksaan Sifilis',
        ],
    },
    {
        title: 'Pemeriksaan Penunjang',
        description: 'Pemeriksaan untuk mengevaluasi fungsi organ dan kondisi fisik melalui metode diagnostik.',
        icon: ScanLine,
        color: 'turquoise',
        services: [
            'Elektrokardiografi (EKG)',
            'Treadmill Jantung',
            'Audiometri',
            'Spirometri',
            'Rontgen Dada (Chest X-Ray)',
            'Pemeriksaan Visus',
        ],
    },
    {
        title: 'Pemeriksaan Narkoba dan Alkohol',
        description: 'Layanan pemeriksaan untuk mendeteksi keberadaan zat tertentu dalam tubuh.',
        icon: TestTube,
        color: 'blue',
        services: ['Pemeriksaan Narkoba', 'Pemeriksaan Alkohol'],
    },
    {
        title: 'Pemeriksaan Fisik dan Surat Keterangan',
        description:
            'Pemeriksaan kondisi kesehatan untuk mendukung kebutuhan administrasi dan dokumentasi kesehatan.',
        icon: FileCheck,
        color: 'turquoise',
        services: [
            'Pemeriksaan Fisik Umum',
            'Surat Keterangan Berbadan Sehat (SKBS)',
            'Surat Keterangan Bebas Narkoba (SKBN)',
            'Surat Keterangan Sehat (SKS)',
        ],
    },
];
