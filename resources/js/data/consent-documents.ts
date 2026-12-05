import type { ConsentDocumentContent, ConsentDocumentKey } from '@/types';

/**
 * Isi seluruh dokumen persetujuan pasien.
 *
 * Satu sumber data ini dipakai oleh halaman baca dokumen (`/consent/{key}`),
 * kartu pilihan persetujuan, dan surat pada halaman preview.
 */
export const consentDocuments: ConsentDocumentContent[] = [
    {
        key: 'mcu',
        label: 'DOKUMEN PERSETUJUAN 1',
        pageTitle: 'Informed Consent',
        documentTitle: 'Pernyataan Persetujuan Pemeriksaan Kesehatan',
        shortTitle: 'Informed Consent MCU',
        summary:
            'Informasi mengenai pemeriksaan Medical Check Up, tujuan pemeriksaan, serta persetujuan pasien.',
        intro: 'Silakan baca seluruh pernyataan berikut dengan saksama sebelum menentukan pilihan persetujuan.',
        preamble:
            'Untuk memenuhi dan sesuai dengan peraturan perundang-undangan khususnya Kepmen 1827.K.30.MEM.2018, jika setiap pekerja wajib melakukan pemeriksaan kesehatan, maka dengan ini menyatakan hal-hal sebagai berikut:',
        clauses: [
            'Bahwa semua informasi dan penjelasan yang saya berikan sehubungan dengan proses pemeriksaan kesehatan atau Medical Check Up (MCU) yang dipersyaratkan oleh Klinik Sagraha Husada Medika adalah benar adanya dan saya bersedia menerima segala konsekuensi yang diberikan oleh Klinik Sagraha Husada Medika apabila ternyata di kemudian hari penjelasan yang saya berikan tersebut tidak benar, baik sebagian maupun seluruhnya.',
            'Menyetujui dan tidak keberatan apabila seluruh hasil dan informasi pemeriksaan kesehatan atau Medical Check Up, termasuk isi dari informasi rekam medis, yang dilakukan terhadap diri saya disampaikan oleh dokter pemeriksa kepada perwakilan yang berwenang di Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja untuk dipergunakan bagi keperluan dan kepentingan Keselamatan dan Kesehatan Kerja di Klinik Sagraha Husada Medika sepenuhnya.',
            'Mengakui dan menerima bahwa MCU yang dipersyaratkan oleh Klinik Sagraha Husada Medika merupakan bagian tidak terpisahkan dari operasional di Klinik Sagraha Husada Medika, sehingga hasil dan kesimpulan akhir dari MCU sepenuhnya menjadi hak dan wewenang Klinik Sagraha Husada Medika.',
            'Untuk selanjutnya dan seterusnya, menyetujui dan tidak keberatan apabila seluruh informasi rekam medis tentang keadaan kesehatan dan penyakit saya untuk diketahui oleh perwakilan yang berwenang di Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja untuk dipergunakan bagi keperluan dan kepentingan sumber daya manusia dan Keselamatan dan Kesehatan Kerja di Klinik Sagraha Husada Medika sepenuhnya.',
            'Membebaskan Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja dan tidak akan pada waktu kapanpun sekarang maupun pada masa depan, mengajukan gugatan ataupun tuntutan baik perdata maupun pidana atau dalam bentuk apapun mengenai hal ini terhadap Klinik Sagraha Husada Medika dan perusahaan tempat saya (sedang/akan) bekerja termasuk para direksi, komisaris, manager, staff, dan para karyawan lainnya termasuk tetapi tidak terbatas pada pengadilan hubungan industrial, pengadilan negeri, pengadilan lainnya, atau dalam persidangan apapun atau lembaga apapun sehubungan dengan hal-hal tersebut di atas.',
        ],
        numbered: true,
        closing:
            'Demikian Pernyataan ini saya buat secara sadar, tanpa adanya paksaan ataupun tekanan dari pihak manapun.',
        note: 'Pastikan Anda telah membaca dan memahami seluruh isi dokumen sebelum memilih setuju atau tidak setuju pada halaman persetujuan.',
    },
    {
        key: 'hiv',
        label: 'DOKUMEN PERSETUJUAN 2',
        pageTitle: 'Persetujuan Pemeriksaan HIV',
        documentTitle: 'Pemeriksaan HIV',
        letterTitle: 'Persetujuan Pemeriksaan HIV',
        shortTitle: 'Persetujuan Pemeriksaan HIV',
        summary: 'Informasi mengenai pemeriksaan HIV, tujuan pemeriksaan, dan kerahasiaan hasil.',
        intro: 'Silakan baca informasi mengenai pemeriksaan HIV berikut sebelum menentukan pilihan persetujuan.',
        clauses: [
            'Pemeriksaan HIV merupakan pemeriksaan untuk mengetahui ada atau tidaknya infeksi Human Immunodeficiency Virus (HIV) dalam tubuh seseorang.',
            'Pemeriksaan dilakukan sesuai dengan prosedur dan ketentuan pelayanan kesehatan yang berlaku. Petugas kesehatan akan memberikan penjelasan mengenai pemeriksaan sebelum tindakan dilakukan.',
            'Hasil pemeriksaan merupakan informasi kesehatan pribadi yang bersifat rahasia dan harus dijaga kerahasiaannya sesuai dengan ketentuan peraturan perundang-undangan.',
            'Apabila terdapat hasil pemeriksaan yang memerlukan tindak lanjut, petugas kesehatan akan memberikan informasi dan arahan sesuai prosedur pelayanan kesehatan.',
        ],
        numbered: false,
        note: 'Jika Anda memiliki pertanyaan mengenai pemeriksaan HIV, silakan tanyakan kepada petugas kesehatan sebelum memberikan persetujuan.',
    },
    {
        key: 'narkoba',
        label: 'DOKUMEN PERSETUJUAN 3',
        pageTitle: 'Persetujuan Pemeriksaan Narkoba',
        documentTitle: 'Pernyataan Persetujuan Pemeriksaan Narkoba',
        shortTitle: 'Persetujuan Pemeriksaan Narkoba',
        summary: 'Pernyataan persetujuan pemeriksaan Narkoba dan penyampaian hasil pemeriksaan.',
        intro: 'Silakan baca seluruh pernyataan berikut sebelum menentukan pilihan persetujuan.',
        clauses: [
            'Saya setuju untuk menjalani pemeriksaan kesehatan, baik secara fisik maupun laboratorium, termasuk pemeriksaan Narkoba oleh Klinik Sagraha Husada Medika.',
            'Saya setuju bahwa hasil pemeriksaan Narkoba dapat disampaikan kepada pihak yang berkepentingan sesuai dengan tujuan pemeriksaan dan kebutuhan saya.',
        ],
        numbered: true,
        note: 'Pastikan Anda telah memahami tujuan pemeriksaan dan penyampaian hasil pemeriksaan sebelum memberikan persetujuan.',
    },
    {
        key: 'umum',
        label: 'DOKUMEN PERSETUJUAN',
        pageTitle: 'Persetujuan Umum',
        documentTitle: 'Persetujuan Umum Pelayanan Kesehatan',
        shortTitle: 'Persetujuan Umum (General Consent)',
        summary: 'Persetujuan pemeriksaan dan pengobatan oleh dokter Poli Umum, serta kerahasiaan rekam medis.',
        intro: 'Silakan baca seluruh pernyataan berikut sebelum menentukan pilihan persetujuan.',
        preamble: 'Sehubungan dengan kunjungan saya ke Poli Umum Klinik Sagraha Husada Medika, dengan ini saya menyatakan hal-hal sebagai berikut:',
        clauses: [
            'Saya setuju untuk menjalani pemeriksaan kesehatan, termasuk anamnesis, pengukuran tanda vital, dan pemeriksaan fisik oleh dokter dan tenaga kesehatan Klinik Sagraha Husada Medika.',
            'Saya setuju untuk menerima tindakan medis sederhana dan pengobatan yang diperlukan sesuai hasil pemeriksaan. Untuk tindakan yang berisiko, dokter akan menjelaskan dan meminta persetujuan tersendiri.',
            'Saya memahami bahwa informasi kesehatan saya dicatat dalam rekam medis dan dijaga kerahasiaannya, serta hanya dibuka kepada pihak lain dengan persetujuan saya atau sesuai ketentuan peraturan perundang-undangan.',
            'Saya bersedia memberikan informasi yang benar mengenai keluhan, riwayat penyakit, dan riwayat alergi saya, serta membayar biaya konsultasi dan pengobatan sesuai tarif yang berlaku.',
        ],
        numbered: true,
        closing: 'Demikian persetujuan ini saya buat secara sadar, tanpa adanya paksaan dari pihak manapun.',
        note: 'Bila ada hal yang belum jelas, silakan tanyakan kepada petugas Front Office atau dokter sebelum memberikan persetujuan.',
    },
];

/** Dokumen yang harus disetujui pasien sesuai jenis kunjungan (sama dengan VisitConsent::documentsFor). */
export function consentDocumentsFor(purpose: 'MCU' | 'GENERAL' | 'CONTROL'): ConsentDocumentContent[] {
    const keys: ConsentDocumentKey[] = purpose === 'MCU' ? ['mcu', 'hiv', 'narkoba'] : ['umum'];

    return consentDocuments.filter((document) => keys.includes(document.key));
}

export function findConsentDocument(key: ConsentDocumentKey): ConsentDocumentContent {
    const document = consentDocuments.find((item) => item.key === key);

    if (!document) {
        throw new Error(`Dokumen persetujuan "${key}" tidak ditemukan.`);
    }

    return document;
}
