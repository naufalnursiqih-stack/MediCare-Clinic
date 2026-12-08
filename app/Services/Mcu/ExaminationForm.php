<?php

namespace App\Services\Mcu;

use Illuminate\Validation\Rule;

/**
 * Susunan formulir Anamnesa & Pemeriksaan Fisik Poli MCU (mengikuti formulir lama klinik).
 *
 * Satu sumber untuk tampilan, validasi, nilai awal, dan ringkasan temuan:
 * - item wajib diberi nilai normal sebagai isian awal, dokter cukup mengubah yang tidak normal;
 * - item opsional dibiarkan kosong dan boleh dilewati;
 * - jawaban tidak normal boleh diberi sisi (kanan/kiri) dan keterangan.
 */
class ExaminationForm
{
    public const ANAMNESIS = 'anamnesis';

    public const PHYSICAL = 'physical';

    public const SIDES = ['Kanan', 'Kiri', 'Kanan & Kiri'];

    /**
     * @var array<string, array{options: array<int, string>, normal: string|null}>
     */
    private const CHOICES = [
        'presence' => ['options' => ['Tidak Ada', 'Ada'], 'normal' => 'Tidak Ada'],
        'yesno' => ['options' => ['Tidak', 'Ya'], 'normal' => 'Tidak'],
        'normal' => ['options' => ['Normal', 'Kelainan'], 'normal' => 'Normal'],
    ];

    /**
     * Semua bagian formulir, disaring menurut jenis kelamin peserta.
     *
     * @return array<int, array{key: string, title: string, group: string, optional: bool, note: string|null, items: array<int, array{key: string, label: string, options: array<int, string>, normal: string|null, sides: bool, optional: bool, acuity: bool}>}>
     */
    public function sections(?string $gender = null): array
    {
        $sections = [];

        foreach ($this->definition() as $section) {
            $items = [];

            foreach ($section['items'] as $item) {
                if ($item['gender'] !== null && $gender !== null && $item['gender'] !== $gender) {
                    continue;
                }

                unset($item['gender']);
                $item['key'] = $section['key'].'.'.$item['key'];
                $item['optional'] = $section['optional'] || $item['optional'];
                $items[] = $item;
            }

            $sections[] = [...$section, 'items' => $items];
        }

        return $sections;
    }

    /**
     * Isian awal: item wajib bernilai normal, item opsional kosong.
     *
     * @return array<string, array{value: string|null, side: string|null, note: string|null}>
     */
    public function defaults(string $group, ?string $gender): array
    {
        return collect($this->items($group, $gender))
            ->map(fn (array $item) => [
                'value' => $item['optional'] ? null : ($item['normal'] ?? $item['options'][0]),
                'side' => null,
                'note' => null,
            ])
            ->all();
    }

    /**
     * Aturan validasi untuk satu kelompok jawaban (mis. `physical_exam.*`).
     *
     * @return array<string, mixed>
     */
    public function rules(string $field, string $group, ?string $gender): array
    {
        $rules = [$field => ['array']];

        foreach ($this->items($group, $gender) as $key => $item) {
            $prefix = $field.'.'.$this->inputKey($key);

            $rules["{$prefix}.value"] = [$item['optional'] ? 'nullable' : 'required', Rule::in($item['options'])];
            $rules["{$prefix}.side"] = ['nullable', Rule::in(self::SIDES)];
            $rules["{$prefix}.note"] = ['nullable', 'string', 'max:255'];

            if ($item['acuity']) {
                $rules["{$prefix}.right"] = ['nullable', 'string', 'max:20'];
                $rules["{$prefix}.left"] = ['nullable', 'string', 'max:20'];
                $rules["{$prefix}.glasses"] = ['nullable', Rule::in(self::CHOICES['yesno']['options'])];
            }
        }

        return $rules;
    }

    /**
     * Pesan validasi "<item> wajib diisi." untuk setiap item wajib.
     *
     * @return array<string, string>
     */
    public function messages(string $field, string $group, ?string $gender): array
    {
        return collect($this->items($group, $gender))
            ->reject(fn (array $item) => $item['optional'])
            ->mapWithKeys(fn (array $item, string $key) => [
                "{$field}.{$this->inputKey($key)}.value.required" => "{$item['label']} wajib diisi.",
            ])
            ->all();
    }

    /**
     * Rapikan jawaban tervalidasi: hanya item yang dikenal, sisi & keterangan hanya untuk jawaban tidak normal.
     * Item ketajaman (visus jauh) menyimpan nilai kanan/kiri & kacamata, baik normal maupun kelainan.
     *
     * @param  array<string, mixed>  $answers  jawaban dengan kunci input (titik diganti "__")
     * @return array<string, array{value: string|null, side: string|null, note: string|null, right?: string|null, left?: string|null, glasses?: string|null}>
     */
    public function normalize(array $answers, string $group, ?string $gender): array
    {
        $normalized = [];

        foreach ($this->items($group, $gender) as $key => $item) {
            $answer = $answers[$this->inputKey($key)] ?? [];
            $value = $answer['value'] ?? null;
            $isAbnormal = $value !== null && $item['normal'] !== null && $value !== $item['normal'];

            $normalized[$key] = [
                'value' => $value,
                'side' => $isAbnormal && $item['sides'] && ! $item['acuity'] ? ($answer['side'] ?? null) : null,
                'note' => $isAbnormal ? (trim((string) ($answer['note'] ?? '')) ?: null) : null,
            ];

            if ($item['acuity']) {
                foreach (['right', 'left', 'glasses'] as $field) {
                    $normalized[$key][$field] = $value !== null ? (trim((string) ($answer[$field] ?? '')) ?: null) : null;
                }
            }
        }

        return $normalized;
    }

    /**
     * Temuan pemeriksaan fisik (jawaban tidak normal) untuk resume & usulan Fit to Work.
     *
     * @param  array<string, array{value: string|null, side?: string|null, note?: string|null}>  $answers
     * @return array<string, string> {"Mata · Katarak": "Ada (Kanan) – keruh"}
     */
    public function findings(array $answers, ?string $gender): array
    {
        $findings = [];
        $sections = collect($this->sections($gender))->keyBy('key');

        foreach ($this->items(self::PHYSICAL, $gender) as $key => $item) {
            $answer = $answers[$key] ?? null;
            $value = $answer['value'] ?? null;

            if ($value === null || $item['normal'] === null || $value === $item['normal']) {
                continue;
            }

            $title = $sections[explode('.', $key)[0]]['title'];
            $findings["{$title} · {$item['label']}"] = $value
                .(! empty($answer['side']) ? " ({$answer['side']})" : '')
                .(($acuity = self::acuityText($answer)) !== '' ? " ({$acuity})" : '')
                .(! empty($answer['note']) ? " – {$answer['note']}" : '');
        }

        return $findings;
    }

    /**
     * Ringkasan ketajaman penglihatan, contoh: "Kanan 6/12, Kiri 6/9, berkacamata".
     *
     * @param  array<string, mixed>  $answer
     */
    public static function acuityText(array $answer): string
    {
        return collect([
            ! empty($answer['right']) ? "Kanan {$answer['right']}" : null,
            ! empty($answer['left']) ? "Kiri {$answer['left']}" : null,
            match ($answer['glasses'] ?? null) {
                'Ya' => 'berkacamata',
                'Tidak' => 'tanpa kacamata',
                default => null,
            },
        ])->filter()->implode(', ');
    }

    /**
     * Penyakit terdahulu yang dijawab "Ya".
     *
     * @param  array<string, array{value: string|null}>  $answers
     * @return array<int, string>
     */
    public function medicalHistory(array $answers, ?string $gender): array
    {
        return collect($this->items(self::ANAMNESIS, $gender))
            ->filter(fn (array $item, string $key) => str_starts_with($key, 'riwayat.') && ($answers[$key]['value'] ?? null) === 'Ya')
            ->pluck('label')
            ->values()
            ->all();
    }

    /**
     * Kunci item di input form. Titik diganti "__" agar tidak dibaca sebagai array bersarang.
     */
    public function inputKey(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    /**
     * @return array<string, array{key: string, label: string, options: array<int, string>, normal: string|null, sides: bool, optional: bool, acuity: bool}>
     */
    private function items(string $group, ?string $gender): array
    {
        return collect($this->sections($gender))
            ->where('group', $group)
            ->flatMap(fn (array $section) => $section['items'])
            ->keyBy('key')
            ->all();
    }

    /**
     * @return array<int, array{key: string, title: string, group: string, optional: bool, note: string|null, items: array<int, array{key: string, label: string, options: array<int, string>, normal: string|null, sides: bool, optional: bool, acuity: bool, gender: string|null}>}>
     */
    private function definition(): array
    {
        return [
            $this->section('keluhan', 'Keluhan Saat Ini', self::ANAMNESIS, [
                $this->item('pusing', 'Pusing'),
                $this->item('berkunang', 'Berkunang-kunang'),
                $this->item('demam', 'Demam'),
                $this->item('pilek', 'Pilek'),
                $this->item('batuk', 'Batuk lama / keras'),
                $this->item('sesak', 'Sesak napas'),
                $this->item('nyeri_dada', 'Nyeri dada'),
                $this->item('nyeri_ulu_hati', 'Nyeri ulu hati'),
                $this->item('diare', 'Diare'),
                $this->item('obstipasi', 'Obstipasi'),
                $this->item('mimisan', 'Mimisan'),
                $this->item('susah_tidur', 'Susah tidur'),
                $this->item('cedera', 'Cedera'),
                $this->item('dismenore', 'Dismenore', gender: 'P'),
            ]),
            $this->section('riwayat', 'Riwayat Penyakit Terdahulu (Yang Pernah Diderita)', self::ANAMNESIS, [
                $this->item('hipertensi', 'Hipertensi', 'yesno'),
                $this->item('hipotensi', 'Hipotensi', 'yesno'),
                $this->item('jantung', 'Penyakit jantung', 'yesno'),
                $this->item('kolesterol', 'Kolesterol', 'yesno'),
                $this->item('pembuluh_darah', 'Penyakit pembuluh darah', 'yesno'),
                $this->item('ginjal', 'Penyakit ginjal', 'yesno'),
                $this->item('paru', 'Penyakit paru-paru', 'yesno'),
                $this->item('asma', 'Asma', 'yesno'),
                $this->item('pencernaan', 'Penyakit pencernaan / dispepsia', 'yesno'),
                $this->item('saluran_kencing', 'Penyakit saluran kencing', 'yesno'),
                $this->item('diabetes', 'Diabetes melitus', 'yesno'),
                $this->item('asam_urat', 'Asam urat', 'yesno'),
                $this->item('rheumatik', 'Rheumatik', 'yesno'),
                $this->item('hepatitis', 'Hepatitis', 'yesno'),
                $this->item('typhus', 'Typhus', 'yesno'),
                $this->item('malaria', 'Malaria', 'yesno'),
                $this->item('saraf', 'Penyakit saraf', 'yesno'),
                $this->item('epilepsi', 'Epilepsi', 'yesno'),
                $this->item('alergi', 'Reaksi alergi', 'yesno'),
                $this->item('patah_tulang', 'Patah tulang', 'yesno'),
                $this->item('transfusi', 'Transfusi darah', 'yesno'),
                $this->item('operasi', 'Operasi', 'yesno'),
                $this->item('kandungan', 'Penyakit kandungan', 'yesno', gender: 'P'),
            ]),
            $this->section('kebiasaan', 'Keterangan Lain (Kebiasaan)', self::ANAMNESIS, [
                $this->item('merokok', 'Merokok', 'yesno'),
                $this->item('minuman_keras', 'Minuman keras', 'yesno'),
                $this->item('olahraga', 'Olahraga rutin', ['Ya', 'Tidak'], normal: 'Ya'),
                $this->item('diet', 'Diet khusus', 'yesno'),
                $this->item('obat', 'Obat-obatan rutin', 'yesno'),
            ]),

            $this->section('umum', 'Umum', self::PHYSICAL, [
                $this->item('keadaan_umum', 'Keadaan umum', ['Baik', 'Sedang', 'Buruk']),
                $this->item('keadaan_sakit', 'Keadaan sakit', ['Tidak', 'Ringan', 'Berat']),
                $this->item('kesadaran', 'Kesadaran', ['Kompos mentis', 'Menurun']),
                $this->item('gizi', 'Keadaan gizi', ['Baik', 'Sedang', 'Buruk']),
                $this->item('pertumbuhan', 'Pertumbuhan badan', ['Normal', 'Terganggu']),
                $this->item('habitus', 'Habitus', ['Atletikus', 'Astenikus', 'Piknikus'], normal: null, optional: true),
            ]),
            $this->section('kepala', 'Kepala & Kulit', self::PHYSICAL, [
                $this->item('sianosis', 'Sianosis'),
                $this->item('dispnoe', 'Dispnoe'),
                $this->item('turgor', 'Turgor', ['Normal', 'Dehidrasi ringan', 'Dehidrasi sedang', 'Dehidrasi berat']),
                $this->item('keringat', 'Keringat', ['Normal', 'Berlebih']),
                $this->item('alergi', 'Alergi kulit'),
                $this->item('tinea', 'Tinea versikolor'),
                $this->item('eksema', 'Eksema'),
            ]),
            $this->section('mata', 'Mata', self::PHYSICAL, [
                $this->item('pterigium', 'Pterigium', sides: true),
                $this->item('exophthalmus', 'Exophthalmus', sides: true),
                $this->item('katarak', 'Katarak', sides: true),
                $this->item('konjungtivitis', 'Konjungtivitis', sides: true),
                $this->item('strabismus', 'Strabismus', sides: true),
                $this->item('nebula', 'Nebula / makula', sides: true),
                $this->item('ikterus', 'Ikterus'),
                $this->item('anemis', 'Anemis'),
                $this->item('pupil', 'Pupil', 'normal', sides: true),
                $this->item('buta_warna', 'Buta warna', ['Tidak Ada', 'Parsial', 'Total'], optional: true),
                $this->item('visus_jauh', 'Visus jauh', 'normal', sides: true, optional: true, acuity: true),
                $this->item('visus_dekat', 'Visus dekat', 'normal', sides: true, optional: true),
                $this->item('lapang_pandang', 'Lapang pandang', 'normal', sides: true, optional: true),
            ], note: 'Visus, buta warna, dan lapang pandang opsional — sudah diperiksa di stasiun Poli Mata.'),
            $this->section('telinga', 'Telinga', self::PHYSICAL, [
                $this->item('serumen', 'Serumen', sides: true),
                $this->item('otitis', 'Otitis', sides: true),
                $this->item('membran_timpani', 'Membran timpani', ['Utuh', 'Perforasi'], sides: true),
                $this->item('mastoid', 'Regio mastoid', 'normal', sides: true),
            ]),
            $this->section('hidung', 'Hidung', self::PHYSICAL, [
                $this->item('septum', 'Septum', ['Normal', 'Deviasi']),
                $this->item('selaput_lendir', 'Selaput lendir', 'normal'),
                $this->item('pembengkakan', 'Pembengkakan konka', sides: true),
                $this->item('polip', 'Polip', sides: true),
                $this->item('perdarahan', 'Perdarahan', sides: true),
            ]),
            $this->section('mulut', 'Mulut', self::PHYSICAL, [
                $this->item('lidah', 'Lidah', 'normal'),
                $this->item('bibir', 'Bibir', 'normal'),
                $this->item('gusi', 'Gusi', 'normal'),
                $this->item('tonsil', 'Tonsil', ['T1-T1', 'Membesar']),
                $this->item('faring', 'Faring', ['Normal', 'Hiperemis']),
            ]),
            $this->section('gigi', 'Gigi', self::PHYSICAL, [
                $this->item('kelainan', 'Kelainan gigi', 'normal'),
                $this->item('karang_gigi', 'Karang gigi'),
                $this->item('foetor', 'Foetor ex ore'),
                $this->item('prothesa', 'Gigi palsu / prothesa'),
            ], note: 'Odontogram di bawah opsional — isi hanya gigi yang bermasalah.'),
            $this->section('leher', 'Leher', self::PHYSICAL, [
                $this->item('kelenjar_limfe', 'Kelenjar limfe', ['Tidak teraba', 'Teraba']),
                $this->item('tekanan_vena', 'Tekanan vena jugularis', ['Normal', 'Meninggi']),
                $this->item('kelenjar_gondok', 'Kelenjar gondok', ['Normal', 'Membesar']),
                $this->item('trachea', 'Trakea', ['Normal', 'Tertarik', 'Terdorong']),
                $this->item('kaku_kuduk', 'Kaku kuduk'),
            ]),
            $this->section('dada', 'Dada', self::PHYSICAL, [
                $this->item('bentuk', 'Bentuk', ['Simetris', 'Asimetris']),
                $this->item('ictus_cordis', 'Ictus cordis', ['Tidak tampak', 'Tampak']),
                $this->item('sternum', 'Sternum', 'normal'),
                $this->item('mammae', 'Mammae', 'normal', sides: true, optional: true),
            ]),
            $this->section('paru', 'Paru', self::PHYSICAL, [
                $this->item('suara_napas', 'Suara napas', ['Vesikuler', 'Kelainan'], sides: true),
                $this->item('ronki', 'Ronki', sides: true),
                $this->item('wheezing', 'Wheezing', sides: true),
                $this->item('krepitasi', 'Krepitasi', sides: true),
                $this->item('friction_rub', 'Pleural friction rub', sides: true),
            ]),
            $this->section('jantung', 'Jantung', self::PHYSICAL, [
                $this->item('bunyi', 'Bunyi jantung S1-S2', 'normal'),
                $this->item('irama', 'Irama', ['Reguler', 'Ireguler']),
                $this->item('bising', 'Bising / murmur'),
                $this->item('gallop', 'Gallop'),
                $this->item('thrill', 'Thrill'),
            ]),
            $this->section('abdomen', 'Abdomen', self::PHYSICAL, [
                $this->item('bentuk', 'Bentuk', ['Supel', 'Kelainan']),
                $this->item('nyeri_tekan', 'Nyeri tekan'),
                $this->item('hati', 'Hati', ['Tidak membesar', 'Membesar']),
                $this->item('limpa', 'Limpa', ['Tidak membesar', 'Membesar']),
                $this->item('peristaltik', 'Peristaltik', 'normal'),
                $this->item('ascites', 'Ascites'),
                $this->item('hernia', 'Hernia'),
                $this->item('tumor', 'Massa / tumor'),
            ]),
            $this->section('ekstremitas', 'Anggota Tubuh (Atas & Bawah)', self::PHYSICAL, [
                $this->item('pergerakan', 'Pergerakan', 'normal'),
                $this->item('kekuatan', 'Kekuatan otot', ['Normal', 'Menurun'], sides: true),
                $this->item('jari', 'Jari-jari tangan', 'normal'),
                $this->item('edema', 'Edema', sides: true),
                $this->item('sendi', 'Bengkak sendi', sides: true),
                $this->item('deformitas', 'Deformitas', sides: true),
                $this->item('varises', 'Varises', sides: true),
                $this->item('tulang_belakang', 'Tulang belakang', 'normal'),
            ]),
            $this->section('genitalia', 'Genitalia & Rektum', self::PHYSICAL, [
                $this->item('hemoroid', 'Hemoroid'),
                $this->item('hernia_inguinal', 'Hernia inguinalis', sides: true),
                $this->item('genitalia', 'Genitalia eksterna', 'normal'),
            ], optional: true, note: 'Opsional — diperiksa bila ada keluhan atau diminta perusahaan.'),
            $this->section('refleks', 'Refleks', self::PHYSICAL, [
                $this->item('kpr', 'Refleks patella (KPR)', 'normal', sides: true),
                $this->item('apr', 'Refleks achilles (APR)', 'normal', sides: true),
                $this->item('babinski', 'Babinski', ['Negatif', 'Positif'], sides: true),
                $this->item('romberg', 'Romberg', ['Negatif', 'Positif']),
            ], optional: true, note: 'Opsional — diperiksa bila ada keluhan saraf atau untuk pekerjaan berisiko tinggi.'),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{key: string, title: string, group: string, optional: bool, note: string|null, items: array<int, array<string, mixed>>}
     */
    private function section(string $key, string $title, string $group, array $items, bool $optional = false, ?string $note = null): array
    {
        return compact('key', 'title', 'group', 'optional', 'note', 'items');
    }

    /**
     * @param  string|array<int, string>  $choice  nama pilihan baku (presence|yesno|normal) atau daftar pilihan sendiri
     * @param  string|null|false  $normal  nilai normal; false = pilihan pertama, null = tidak ada nilai normal (mis. habitus)
     * @param  bool  $acuity  isian ketajaman kanan/kiri & kacamata (visus jauh)
     * @return array{key: string, label: string, options: array<int, string>, normal: string|null, sides: bool, optional: bool, acuity: bool, gender: string|null}
     */
    private function item(string $key, string $label, string|array $choice = 'presence', bool $sides = false, bool $optional = false, ?string $gender = null, string|null|false $normal = false, bool $acuity = false): array
    {
        $options = is_array($choice) ? $choice : self::CHOICES[$choice]['options'];
        $normal = $normal === false ? (is_array($choice) ? $choice[0] : self::CHOICES[$choice]['normal']) : $normal;

        return compact('key', 'label', 'options', 'normal', 'sides', 'optional', 'acuity', 'gender');
    }
}
