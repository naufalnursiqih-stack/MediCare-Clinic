<?php

namespace App\Services\Mcu;

use App\Enums\McuStation;
use App\Models\ArchivedMcuPackage;
use App\Models\McuPackageAddon;
use App\Models\PatientVisit;
use App\Services\Meidac\MeidacApi;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Paket MCU dari backend MEIDAC untuk keperluan pendaftaran:
 * pilihan paket per perusahaan & jenis kelamin, harga kontrak, dan rute stasiun.
 */
class McuPackageCatalog
{
    /**
     * Kata kunci nama unit/kategori/item pemeriksaan → stasiun. Dicek berurutan.
     *
     * @var array<string, McuStation>
     */
    private const STATION_KEYWORDS = [
        'radiologi|rontgen|thora|x-ray|xray' => McuStation::Radiology,
        'spiro' => McuStation::Spirometry,
        'audio' => McuStation::Audiometry,
        'treadmill' => McuStation::Treadmill,
        'ekg|ecg|elektrokardio' => McuStation::Ecg,
        'mata|visus|buta warna|ishihara|refraksi' => McuStation::Eye,
        'lab|hematologi|kimia|urin|darah|imuno|serologi|feses|napza|narkoba|amphetamine|methamphetamine|thc|morphine|cocaine|benzodiazepine|malaria|vivax|falciparum' => McuStation::Laboratory,
    ];

    private readonly MeidacApi $api;

    public function __construct(MeidacApi $api)
    {
        $this->api = $api->as('cms');
    }

    /**
     * Pilihan paket untuk pasien. Perusahaan berkontrak hanya mendapat paket kontraknya (dengan harga khusus);
     * pasien tanpa kontrak hanya mendapat paket bertanda paket umum. Lalu disaring sesuai jenis kelamin
     * (nama paket berisi MALE / FEMALE).
     *
     * `preselect` false berarti belum ada paket umum yang ditandai: semua paket aktif ditawarkan
     * dan petugas wajib memilih sendiri (tidak ada paket yang terpilih otomatis).
     *
     * @return array{contracted: bool, preselect: bool, options: array<int, array{id: int, code: string, name: string, price: float, normalPrice: float}>}
     */
    public function optionsFor(?int $companyId, ?string $gender): array
    {
        $this->skippedContracts = [];
        $contracted = $companyId ? $this->companyPackages($companyId) : [];
        // Paket khusus milik perusahaan lain tidak pernah ditawarkan.
        $ownedByOthers = McuPackageAddon::packageIdsOwnedByOthers($companyId);
        $withoutOwned = fn (array $options) => array_values(array_filter($options, fn (array $option) => ! in_array($option['id'], $ownedByOthers, true)));
        $contracted = $withoutOwned($contracted);

        // Paket khusus perusahaan ini tetap ditawarkan walau baris kontraknya di backend belum ada
        // (mis. gagal tersimpan saat paket dibuat), dengan harga paket.
        if ($companyId) {
            $contractedIds = array_column($contracted, 'id');
            $ownedIds = McuPackageAddon::packageIdsOwnedBy($companyId);

            foreach ($this->activePackages() as $package) {
                if (in_array($package['id'], $ownedIds, true) && ! in_array($package['id'], $contractedIds, true)) {
                    $contracted[] = $package;
                }
            }
        }
        $general = $contracted === [] ? $withoutOwned($this->generalPackages()) : [];
        $options = match (true) {
            $contracted !== [] => $contracted,
            $general !== [] => $general,
            default => $withoutOwned($this->activePackages()),
        };

        $matching = array_values(array_filter($options, fn (array $option) => $this->matchesGender($option['name'], $gender)));

        return [
            // Paket kontrak perusahaan yang tidak ditawarkan beserta alasannya (mis. status paket DRAFT).
            'skippedContracts' => $this->skippedContracts,
            'contracted' => $contracted !== [],
            'preselect' => $contracted !== [] || $general !== [],
            'options' => $matching !== [] ? $matching : $options,
        ];
    }

    /**
     * Satu pilihan paket (dengan harga kontrak bila ada).
     *
     * @return array{id: int, code: string, name: string, price: float, normalPrice: float}|null
     */
    public function find(int $packageId, ?int $companyId): ?array
    {
        $options = [...($companyId ? $this->companyPackages($companyId) : []), ...$this->activePackages()];

        return collect($options)->firstWhere('id', $packageId);
    }

    /** Item tes kehamilan: otomatis hanya untuk pasien perempuan (FO-3). */
    private const PREGNANCY_PATTERN = '/hamil|hcg|pregnan/i';

    /**
     * Isi pemeriksaan paket dari backend.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws ValidationException bila backend gagal
     */
    public function packageExaminations(int $packageId): array
    {
        try {
            $package = $this->api->cachedGet("mcu-packages/{$packageId}")->array();
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'mcu_package_id' => 'Isi paket gagal dimuat dari backend MEIDAC. Coba submit lagi; bila berulang, hubungi tim IT.',
            ]);
        }

        return array_values(array_filter(is_array($package['examinations'] ?? null) ? $package['examinations'] : [], 'is_array'));
    }

    /**
     * Rute stasiun dari isi paket. Pemeriksaan fisik (Poli MCU) selalu menjadi stasiun pertama.
     * Visus yang dicentang di checklist paket (pengaturan CMS) ikut menjadi stasiun.
     *
     * Unit ditentukan dari kode unit Penunjang Medis di backend (config clinic.unit_codes); bila kode
     * belum dipetakan, dari nama unit/kategori/pemeriksaan. Bila backend gagal atau isi paket tidak
     * dikenali, pendaftaran DITOLAK (tidak lagi diam-diam memakai rute cadangan).
     *
     * @return array<int, McuStation>
     *
     * @throws ValidationException
     */
    public function stationsFor(int $packageId): array
    {
        return $this->stationsForExaminations($this->packageExaminations($packageId), $packageId);
    }

    /**
     * Rute stasiun dari daftar pemeriksaan (paket, atau isi yang disesuaikan FO untuk satu kunjungan).
     *
     * @param  array<int, array<string, mixed>>  $examinations
     * @return array<int, McuStation>
     *
     * @throws ValidationException
     */
    public function stationsForExaminations(array $examinations, int $packageId): array
    {
        $found = [McuStation::Physical->value => McuStation::Physical];

        foreach ($examinations as $examination) {
            if (is_array($examination) && ($station = $this->stationForExamination($examination))) {
                $found[$station->value] = $station;
            }
        }

        if (McuPackageAddon::includesVisus($packageId)) {
            $found[McuStation::Eye->value] = McuStation::Eye;
        }

        // L5: treadmill selalu tambahan (dicentang FO, ada harganya), bukan isi paket.
        // Item treadmill yang terlanjur dicentang di checklist paket diabaikan.
        unset($found[McuStation::Treadmill->value]);

        if (count($found) === 1) {
            throw ValidationException::withMessages([
                'mcu_package_id' => 'Isi pemeriksaan belum berisi pemeriksaan penunjang yang dikenali. Lengkapi isi paket di Master Paket MCU atau centang pemeriksaannya.',
            ]);
        }

        return array_values(array_filter(McuStation::cases(), fn (McuStation $station) => isset($found[$station->value])));
    }

    /**
     * Seperti stationsFor, tetapi tanpa error (untuk penanda di daftar pilihan paket).
     *
     * @return array<int, McuStation>
     */
    public function stationsOrEmpty(int $packageId): array
    {
        return rescue(fn () => $this->stationsFor($packageId), [], false);
    }

    /**
     * Daftar pemeriksaan satu kunjungan (FO-4): isi paket, atau centang yang dipilih FO dari checklist
     * pemeriksaan (pohon Penunjang Medis → kategori → item). Tes kehamilan dibuang untuk pasien laki-laki (FO-3).
     *
     * @param  array<int, int>|null  $selectedIds  null = isi paket apa adanya
     * @param  array<int, array<string, mixed>>  $tree  checklist dari backend (hanya dipakai bila ada item tambahan)
     * @return array{examinations: array<int, array<string, mixed>>, changes: array{added: array<int, string>, removed: array<int, string>}|null}
     */
    public function visitExaminationList(int $packageId, ?array $selectedIds, ?string $gender, array $tree = []): array
    {
        $packageItems = array_map(fn (array $item) => $this->snapshotItem($item), $this->packageExaminations($packageId));
        $changes = null;
        $items = $packageItems;

        if ($selectedIds !== null) {
            $selected = array_map('intval', $selectedIds);
            $packageIds = array_filter(array_column($packageItems, 'id'));
            $items = array_values(array_filter($packageItems, fn (array $item) => $item['id'] === null || in_array($item['id'], $selected, true)));

            foreach ($tree as $unit) {
                foreach ($unit['categories'] ?? [] as $category) {
                    foreach ($category['items'] ?? [] as $item) {
                        $id = (int) ($item['id'] ?? 0);

                        if (in_array($id, $selected, true) && ! in_array($id, $packageIds, true)) {
                            $items[] = $this->snapshotItem([
                                'id' => $id,
                                'name' => $item['name'] ?? '-',
                                'unit' => $item['unit'] ?? null,
                                'category' => ['name' => $category['name'] ?? null, 'unit' => ['name' => $unit['name'] ?? null, 'code' => $unit['code'] ?? null]],
                            ]);
                        }
                    }
                }
            }

            $itemIds = array_column($items, 'id');
            $added = array_values(array_map(fn (array $item) => $item['name'], array_filter($items, fn (array $item) => ! in_array($item['id'], $packageIds, true))));
            $removed = array_values(array_map(fn (array $item) => $item['name'], array_filter($packageItems, fn (array $item) => $item['id'] !== null && ! in_array($item['id'], $itemIds, true))));
            $changes = $added === [] && $removed === [] ? null : ['added' => $added, 'removed' => $removed];
        }

        if (in_array(strtoupper((string) $gender), ['L', 'M', 'MALE', 'LAKI-LAKI'], true)) {
            $items = array_values(array_filter($items, fn (array $item) => ! preg_match(self::PREGNANCY_PATTERN, $item['name'].' '.($item['category']['name'] ?? ''))));
        }

        return ['examinations' => $items, 'changes' => $changes];
    }

    /**
     * Item pemeriksaan kunjungan yang dikerjakan satu stasiun: dari salinan kunjungan, atau isi paket untuk kunjungan lama.
     *
     * @return array<int, array{id: int|null, name: string, unit: string|null, referenceRange: string|null}>
     */
    public function visitExaminationsFor(PatientVisit $visit, McuStation $station): array
    {
        $examinations = is_array($visit->examinations)
            ? $visit->examinations
            : rescue(fn () => $this->visitExaminationList((int) $visit->mcu_package_id, null, $visit->gender)['examinations'], [], false);

        return array_values(array_map(
            fn (array $item) => ['id' => $item['id'], 'name' => $item['name'], 'unit' => $item['unit'], 'referenceRange' => $item['referenceRange'], 'category' => $item['category']['name'] ?? null],
            array_filter($examinations, fn ($item) => is_array($item) && $this->stationForExamination($item) === $station),
        ));
    }

    /**
     * @param  array<string, mixed>  $examination
     * @return array{id: int|null, name: string, unit: string|null, referenceRange: string|null, category: array<string, mixed>}
     */
    private function snapshotItem(array $examination): array
    {
        return [
            'id' => isset($examination['id']) ? (int) $examination['id'] : null,
            'name' => (string) ($examination['name'] ?? '-'),
            'unit' => isset($examination['unit']) && $examination['unit'] !== '' ? (string) $examination['unit'] : null,
            'referenceRange' => isset($examination['referenceRange']) && $examination['referenceRange'] !== '' ? (string) $examination['referenceRange'] : null,
            'category' => [
                'name' => $examination['category']['name'] ?? null,
                'unit' => [
                    'name' => $examination['category']['unit']['name'] ?? null,
                    'code' => $examination['category']['unit']['code'] ?? null,
                ],
            ],
        ];
    }

    /**
     * Unit satu pemeriksaan: kode unit Penunjang Medis bila sudah dipetakan, selain itu dari teks.
     *
     * @param  array<string, mixed>  $examination
     */
    private function stationForExamination(array $examination): ?McuStation
    {
        $unitCode = strtoupper((string) ($examination['category']['unit']['code'] ?? ''));
        $mapped = $unitCode !== '' ? (config('clinic.unit_codes')[$unitCode] ?? null) : null;

        if ($mapped !== null && ($station = McuStation::tryFrom($mapped))) {
            return $station;
        }

        return $this->stationForText(implode(' ', [
            $examination['category']['unit']['name'] ?? '',
            $examination['category']['name'] ?? '',
            $examination['name'] ?? '',
        ]));
    }

    private function stationForText(string $text): ?McuStation
    {
        $text = strtolower($text);

        foreach (self::STATION_KEYWORDS as $pattern => $station) {
            if (preg_match('/'.$pattern.'/', $text)) {
                return $station;
            }
        }

        return null;
    }

    private function matchesGender(string $name, ?string $gender): bool
    {
        $name = strtoupper($name);
        $isFemale = str_contains($name, 'FEMALE') || str_contains($name, 'WANITA');
        $isMale = ! $isFemale && (str_contains($name, 'MALE') || str_contains($name, 'PRIA'));

        return match ($gender) {
            'L' => ! $isFemale,
            'P' => ! $isMale,
            default => true,
        };
    }

    /**
     * @return array<int, array{id: int, code: string, name: string, price: float, normalPrice: float}>
     */
    private function activePackages(): array
    {
        $packages = rescue(fn () => $this->api->cachedGet('mcu-packages', ['status' => 'ACTIVE', 'limit' => 100])->array(), [], false);

        $archivedIds = ArchivedMcuPackage::packageIds();

        return array_values(array_map(fn (array $package) => [
            'id' => (int) $package['id'],
            'code' => (string) ($package['code'] ?? ''),
            'name' => (string) ($package['name'] ?? '-'),
            'price' => (float) ($package['price'] ?? 0),
            'normalPrice' => (float) ($package['price'] ?? 0),
        ], array_filter($packages, fn ($package) => is_array($package) && isset($package['id']) && ! in_array((int) $package['id'], $archivedIds, true))));
    }

    /**
     * Paket aktif bertanda paket umum/perorangan (pengaturan CMS).
     *
     * @return array<int, array{id: int, code: string, name: string, price: float, normalPrice: float}>
     */
    private function generalPackages(): array
    {
        $generalIds = McuPackageAddon::generalPackageIds();

        if ($generalIds === []) {
            return [];
        }

        return array_values(array_filter($this->activePackages(), fn (array $option) => in_array($option['id'], $generalIds, true)));
    }

    /**
     * Paket kontrak perusahaan (GET companies/{id}/mcu-packages), hanya yang aktif.
     *
     * @return array<int, array{id: int, code: string, name: string, price: float, normalPrice: float}>
     */
    /** @var array<int, string> */
    private array $skippedContracts = [];

    private function companyPackages(int $companyId): array
    {
        $rows = rescue(fn () => $this->api->cachedGet("companies/{$companyId}/mcu-packages")->array(), [], false);

        $options = [];
        $this->skippedContracts = [];
        $archivedIds = ArchivedMcuPackage::packageIds();

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $package = $row['mcuPackage'] ?? $row['package'] ?? $row;
            $id = $row['mcuPackageId'] ?? $package['id'] ?? null;
            $name = (string) ($package['name'] ?? 'Paket #'.$id);

            // Kontrak/paket yang tidak aktif tidak ditawarkan; alasannya ditampilkan ke FO.
            $reason = match (true) {
                $id === null => null,
                ($row['status'] ?? 'ACTIVE') !== 'ACTIVE' => 'kontrak '.mb_strtolower((string) $row['status']),
                in_array((int) $id, $archivedIds, true) => 'paket sudah dihapus',
                ($package['status'] ?? 'ACTIVE') !== 'ACTIVE' => 'status paket '.($package['status'] ?? '-'),
                default => '',
            };

            if ($reason !== '') {
                if ($reason !== null) {
                    $this->skippedContracts[] = "{$name} ({$reason})";
                }

                continue;
            }

            $normalPrice = (float) ($package['price'] ?? 0);

            $options[] = [
                'id' => (int) $id,
                'code' => (string) ($row['packageCodeAlias'] ?? $package['code'] ?? ''),
                'name' => (string) ($package['name'] ?? 'Paket #'.$id),
                'price' => isset($row['customPrice']) ? (float) $row['customPrice'] : $normalPrice,
                'normalPrice' => $normalPrice,
            ];
        }

        return $options;
    }
}
