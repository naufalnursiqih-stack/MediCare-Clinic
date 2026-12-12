<?php

namespace App\Support;

/**
 * Isi awal Master Consent (dipakai migrasi saat tabel dibuat). Setelah itu isi dikelola Super User
 * lewat CMS → Master Consent; setiap perubahan menjadi versi baru.
 *
 * Teks HIV & narkoba menyebut secara eksplisit bahwa hasil diserahkan ke perusahaan (keputusan diskusi A1).
 * Sebaiknya ditinjau penanggung jawab medis/legal klinik sebelum dipakai.
 */
final class DefaultConsentTemplates
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            [
                'key' => 'mcu',
                'purposes' => ['MCU'],
                'is_required' => true,
                'frequency' => 'EVERY_VISIT',
                'sort_order' => 1,
                'content' => [
                    'label' => 'DOKUMEN PERSETUJUAN 1',
                    'pageTitle' => 'Informed Consent',
                    'documentTitle' => 'Pernyataan Persetujuan Pemeriksaan Kesehatan',
                    'letterTitle' => null,
                    'shortTitle' => 'Informed Consent MCU',
                    'summary' => 'Informasi mengenai pemeriksaan Medical Check Up, tujuan pemeriksaan, serta persetujuan pasien.',
                    'intro' => 'Silakan baca seluruh pernyataan berikut dengan saksama sebelum memberikan persetujuan.',
                    'preamble' => 'Untuk memenuhi dan sesuai dengan peraturan perundang-undangan khususnya Kepmen 1827.K.30.MEM.2018, jika setiap pekerja wajib melakukan pemeriksaan kesehatan, maka dengan ini menyatakan hal-hal sebagai berikut:',
                    'clauses' => [
                        'Bahwa semua informasi dan penjelasan yang saya berikan sehubungan dengan proses pemeriksaan kesehatan atau Medical Check Up (MCU) yang dipersyaratkan oleh Klinik Klinika Medika Utama adalah benar adanya dan saya bersedia menerima segala konsekuensi yang diberikan oleh Klinik Klinika Medika Utama apabila ternyata di kemudian hari penjelasan yang saya berikan tersebut tidak benar, baik sebagian maupun seluruhnya.',
                        'Menyetujui dan tidak keberatan apabila seluruh hasil dan informasi pemeriksaan kesehatan atau Medical Check Up, termasuk isi dari informasi rekam medis, yang dilakukan terhadap diri saya disampaikan oleh dokter pemeriksa kepada perwakilan yang berwenang di Klinik Klinika Medika Utama dan perusahaan tempat saya (sedang/akan) bekerja untuk dipergunakan bagi keperluan dan kepentingan Keselamatan dan Kesehatan Kerja di Klinik Klinika Medika Utama sepenuhnya.',
                        'Mengakui dan menerima bahwa MCU yang dipersyaratkan oleh Klinik Klinika Medika Utama merupakan bagian tidak terpisahkan dari operasional di Klinik Klinika Medika Utama, sehingga hasil dan kesimpulan akhir dari MCU sepenuhnya menjadi hak dan wewenang Klinik Klinika Medika Utama.',
                        'Untuk selanjutnya dan seterusnya, menyetujui dan tidak keberatan apabila seluruh informasi rekam medis tentang keadaan kesehatan dan penyakit saya untuk diketahui oleh perwakilan yang berwenang di Klinik Klinika Medika Utama dan perusahaan tempat saya (sedang/akan) bekerja untuk dipergunakan bagi keperluan dan kepentingan sumber daya manusia dan Keselamatan dan Kesehatan Kerja di Klinik Klinika Medika Utama sepenuhnya.',
                        'Membebaskan Klinik Klinika Medika Utama dan perusahaan tempat saya (sedang/akan) bekerja dan tidak akan pada waktu kapanpun sekarang maupun pada masa depan, mengajukan gugatan ataupun tuntutan baik perdata maupun pidana atau dalam bentuk apapun mengenai hal ini terhadap Klinik Klinika Medika Utama dan perusahaan tempat saya (sedang/akan) bekerja termasuk para direksi, komisaris, manager, staff, dan para karyawan lainnya termasuk tetapi tidak terbatas pada pengadilan hubungan industrial, pengadilan negeri, pengadilan lainnya, atau dalam persidangan apapun atau lembaga apapun sehubungan dengan hal-hal tersebut di atas.',
                    ],
                    'numbered' => true,
                    'closing' => 'Demikian Pernyataan ini saya buat secara sadar, tanpa adanya paksaan ataupun tekanan dari pihak manapun.',
                    'note' => 'Pastikan Anda telah membaca dan memahami seluruh isi dokumen. Bila ada yang belum jelas, tekan "Saya belum setuju / ada pertanyaan" dan petugas Front Office akan menjelaskan.',
                ],
            ],
            [
                'key' => 'hiv',
                'purposes' => ['MCU'],
                'is_required' => true,
                'frequency' => 'EVERY_VISIT',
                'sort_order' => 2,
                'content' => [
                    'label' => 'DOKUMEN PERSETUJUAN 2',
                    'pageTitle' => 'Persetujuan Pemeriksaan HIV',
                    'documentTitle' => 'Pemeriksaan HIV',
                    'letterTitle' => 'Persetujuan Pemeriksaan HIV',
                    'shortTitle' => 'Persetujuan Pemeriksaan HIV',
                    'summary' => 'Informasi mengenai pemeriksaan HIV, tujuan pemeriksaan, dan penyerahan hasil kepada perusahaan.',
                    'intro' => 'Silakan baca informasi mengenai pemeriksaan HIV berikut sebelum memberikan persetujuan.',
                    'preamble' => null,
                    'clauses' => [
                        'Pemeriksaan HIV merupakan pemeriksaan untuk mengetahui ada atau tidaknya infeksi Human Immunodeficiency Virus (HIV) dalam tubuh seseorang.',
                        'Pemeriksaan dilakukan sesuai dengan prosedur dan ketentuan pelayanan kesehatan yang berlaku. Petugas kesehatan akan memberikan penjelasan mengenai pemeriksaan sebelum tindakan dilakukan.',
                        'Saya memahami dan menyetujui bahwa hasil pemeriksaan HIV menjadi bagian dari laporan hasil Medical Check Up yang diserahkan kepada perusahaan tempat saya (sedang/akan) bekerja.',
                        'Apabila terdapat hasil pemeriksaan yang memerlukan tindak lanjut, petugas kesehatan akan memberikan informasi dan arahan sesuai prosedur pelayanan kesehatan.',
                    ],
                    'numbered' => false,
                    'closing' => null,
                    'note' => 'Jika Anda memiliki pertanyaan mengenai pemeriksaan HIV, tanyakan kepada petugas kesehatan sebelum memberikan persetujuan.',
                ],
            ],
            [
                'key' => 'narkoba',
                'purposes' => ['MCU'],
                'is_required' => true,
                'frequency' => 'EVERY_VISIT',
                'sort_order' => 3,
                'content' => [
                    'label' => 'DOKUMEN PERSETUJUAN 3',
                    'pageTitle' => 'Persetujuan Pemeriksaan Narkoba',
                    'documentTitle' => 'Pernyataan Persetujuan Pemeriksaan Narkoba',
                    'letterTitle' => null,
                    'shortTitle' => 'Persetujuan Pemeriksaan Narkoba',
                    'summary' => 'Pernyataan persetujuan pemeriksaan narkoba dan penyerahan hasil kepada perusahaan.',
                    'intro' => 'Silakan baca seluruh pernyataan berikut sebelum memberikan persetujuan.',
                    'preamble' => null,
                    'clauses' => [
                        'Saya setuju untuk menjalani pemeriksaan kesehatan, baik secara fisik maupun laboratorium, termasuk pemeriksaan narkoba oleh Klinik Klinika Medika Utama.',
                        'Saya memahami dan menyetujui bahwa hasil pemeriksaan narkoba menjadi bagian dari laporan hasil Medical Check Up yang diserahkan kepada perusahaan tempat saya (sedang/akan) bekerja.',
                    ],
                    'numbered' => true,
                    'closing' => null,
                    'note' => 'Pastikan Anda telah memahami tujuan pemeriksaan dan penyerahan hasil pemeriksaan sebelum memberikan persetujuan.',
                ],
            ],
            [
                'key' => 'umum',
                'purposes' => ['GENERAL'],
                'is_required' => true,
                'frequency' => 'YEARLY',
                'sort_order' => 1,
                'content' => [
                    'label' => 'DOKUMEN PERSETUJUAN',
                    'pageTitle' => 'Persetujuan Umum',
                    'documentTitle' => 'Persetujuan Umum Pelayanan Kesehatan',
                    'letterTitle' => null,
                    'shortTitle' => 'Persetujuan Umum (General Consent)',
                    'summary' => 'Persetujuan pemeriksaan dan pengobatan oleh dokter, serta kerahasiaan rekam medis. Berlaku satu tahun.',
                    'intro' => 'Silakan baca seluruh pernyataan berikut sebelum memberikan persetujuan.',
                    'preamble' => 'Sehubungan dengan kunjungan saya ke Pelayanan Umum (berobat atau kontrol) Klinik Klinika Medika Utama, dengan ini saya menyatakan hal-hal sebagai berikut:',
                    'clauses' => [
                        'Saya setuju untuk menjalani pemeriksaan kesehatan, termasuk anamnesis, pengukuran tanda vital, dan pemeriksaan fisik oleh dokter dan tenaga kesehatan Klinik Klinika Medika Utama.',
                        'Saya setuju untuk menerima tindakan medis sederhana dan pengobatan yang diperlukan sesuai hasil pemeriksaan. Untuk tindakan yang berisiko, dokter akan menjelaskan dan meminta persetujuan tersendiri.',
                        'Saya memahami bahwa informasi kesehatan saya dicatat dalam rekam medis dan dijaga kerahasiaannya, serta hanya dibuka kepada pihak lain dengan persetujuan saya atau sesuai ketentuan peraturan perundang-undangan.',
                        'Saya bersedia memberikan informasi yang benar mengenai keluhan, riwayat penyakit, dan riwayat alergi saya, serta membayar biaya konsultasi dan pengobatan sesuai tarif yang berlaku.',
                    ],
                    'numbered' => true,
                    'closing' => 'Demikian persetujuan ini saya buat secara sadar, tanpa adanya paksaan dari pihak manapun.',
                    'note' => 'Persetujuan ini berlaku satu tahun. Bila ada hal yang belum jelas, tanyakan kepada petugas Front Office atau dokter.',
                ],
            ],
            [
                'key' => 'pelepasan',
                'purposes' => ['MCU', 'GENERAL'],
                'is_required' => true,
                'frequency' => 'EVERY_VISIT',
                'sort_order' => 9,
                'content' => [
                    'label' => 'DOKUMEN PERSETUJUAN',
                    'pageTitle' => 'Persetujuan Penyerahan Hasil ke Perusahaan',
                    'documentTitle' => 'Formulir Persetujuan Pelepasan Informasi Medis',
                    'letterTitle' => null,
                    'shortTitle' => 'Penyerahan Hasil ke Perusahaan',
                    'summary' => 'Persetujuan bahwa hasil pemeriksaan diserahkan kepada perusahaan, bukan kepada perorangan.',
                    'intro' => 'Silakan baca pernyataan berikut sebelum memberikan persetujuan.',
                    'preamble' => 'Dengan ini saya menyatakan hal-hal sebagai berikut:',
                    'clauses' => [
                        'Saya bersedia memberikan informasi isi berkas rekam medis saya kepada pihak yang berwenang di perusahaan tempat saya (sedang/akan) bekerja, untuk kepentingan pekerjaan sesuai kebijakan klinik dan peraturan yang berlaku.',
                        'Saya memahami bahwa laporan hasil pemeriksaan, termasuk hasil laboratorium, pemeriksaan narkoba, dan pemeriksaan HIV bila dilakukan, diserahkan kepada perusahaan dan tidak diserahkan kepada perorangan.',
                        'Tindak lanjut atas hasil pemeriksaan setelah laporan diterima perusahaan menjadi kewenangan perusahaan.',
                    ],
                    'numbered' => true,
                    'closing' => 'Demikian persetujuan ini saya buat secara sadar, tanpa adanya paksaan dari pihak manapun.',
                    'note' => 'Bila ada yang belum jelas, tanyakan kepada petugas Front Office sebelum memberikan persetujuan.',
                ],
            ],
        ];
    }
}
