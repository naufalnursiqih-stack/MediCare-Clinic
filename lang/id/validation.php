<?php

/*
| Pesan validasi Bahasa Indonesia untuk aturan yang dipakai aplikasi ini.
| Aturan lain otomatis memakai bahasa cadangan (en).
*/

return [
    'array' => ':Attribute harus berupa daftar.',
    'after_or_equal' => ':Attribute harus tanggal yang sama atau setelah :date.',
    'before_or_equal' => ':Attribute tidak boleh melebihi :date.',
    'boolean' => ':Attribute harus bernilai ya atau tidak.',
    'date' => ':Attribute bukan tanggal yang valid.',
    'digits' => ':Attribute harus terdiri dari :digits digit angka.',
    'email' => ':Attribute harus berupa alamat email yang valid.',
    'in' => ':Attribute yang dipilih tidak valid.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'max' => [
        'string' => ':Attribute maksimal :max karakter.',
        'numeric' => ':Attribute maksimal :max.',
    ],
    'min' => [
        'string' => ':Attribute minimal :min karakter.',
        'numeric' => ':Attribute minimal :min.',
    ],
    'numeric' => ':Attribute harus berupa angka.',
    'present' => ':Attribute wajib dikirim.',
    'required' => ':Attribute wajib diisi.',
    'required_if' => ':Attribute wajib diisi.',
    'required_if_accepted' => ':Attribute wajib diisi.',
    'same' => ':Attribute harus sama dengan :other.',
    'starts_with' => ':Attribute tidak valid.',
    'string' => ':Attribute harus berupa teks.',

    'attributes' => [
        'fullName' => 'nama lengkap',
        'nik' => 'NIK',
        'birthPlace' => 'tempat lahir',
        'birthDate' => 'tanggal lahir',
        'gender' => 'jenis kelamin',
        'nationality' => 'kewarganegaraan',
        'address' => 'alamat',
        'provinceId' => 'provinsi',
        'regencyId' => 'kabupaten/kota',
        'districtId' => 'kecamatan',
        'villageId' => 'kelurahan/desa',
        'phone' => 'nomor telepon',
        'email' => 'email',
        'password' => 'password',
        'confirmPassword' => 'konfirmasi password',
        'companySelection' => 'perusahaan',
        'companyNameOther' => 'nama perusahaan',
        'position' => 'posisi',
        'purpose' => 'tujuan kunjungan',
        'signature' => 'tanda tangan',
        'code' => 'kode',
        'name' => 'nama',
        'categoryId' => 'kategori',
        'basePrice' => 'harga dasar',
        'sortOrder' => 'urutan',
        'price' => 'harga',
        'status' => 'status',
        'contactEmail' => 'email kontak',
        'cooperationType' => 'jenis kerja sama',
        'cooperationStartDate' => 'tanggal mulai kerja sama',
        'cooperationEndDate' => 'tanggal akhir kerja sama',
        'examinationIds' => 'item pemeriksaan',
    ],
];
