<?php

namespace App\Services\Mcu;

use App\Enums\McuStation;
use App\Models\ArchivedMcuPackage;
use App\Models\McuPackageAddon;
use App\Services\Meidac\MeidacApi;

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
        $contracted = $companyId ? $this->companyPackages($companyId) : [];
        // Paket khusus milik perusahaan lain tidak pernah ditawarkan.
        $ownedByOthers = McuPackageAddon::packageIdsOwnedByOthers($companyId);
        $withoutOwned = fn (array $options) => array_values(array_filter($options, fn (array $option) => ! in_array($option['id'], $ownedByOthers, true)));
        $contracted = $withoutOwned($contracted);
        $general = $contracted === [] ? $withoutOwned($this->generalPackages()) : [];
        $options = match (true) {
            $contracted !== [] => $contracted,
            $general !== [] => $general,
            default => $withoutOwned($this->activePackages()),
        };

        $matching = array_values(array_filter($options, fn (array $option) => $this->matchesGender($option['name'], $gender)));

        return [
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

    /**
     * Rute stasiun dari isi paket. Pemeriksaan fisik (Poli MCU) selalu menjadi stasiun pertama.
     * Visus yang dicentang di checklist paket (pengaturan CMS) ikut menjadi stasiun.
     *
     * @return array<int, McuStation>
     */
    public function stationsFor(int $packageId): array
    {
        $package = rescue(fn () => $this->api->cachedGet("mcu-packages/{$packageId}")->array(), [], false);
        $examinations = is_array($package['examinations'] ?? null) ? $package['examinations'] : [];

        $found = [McuStation::Physical->value => McuStation::Physical];

        foreach ($examinations as $examination) {
            $station = $this->stationForText(implode(' ', [
                $examination['category']['unit']['name'] ?? '',
                $examination['category']['name'] ?? '',
                $examination['name'] ?? '',
            ]));

            if ($station) {
                $found[$station->value] = $station;
            }
        }

        if (McuPackageAddon::includesVisus($packageId)) {
            $found[McuStation::Eye->value] = McuStation::Eye;
        }

        if (count($found) === 1) {
            $found[McuStation::Laboratory->value] = McuStation::Laboratory;
        }

        return array_values(array_filter(McuStation::cases(), fn (McuStation $station) => isset($found[$station->value])));
    }

    /**
     * Item pemeriksaan paket yang dikerjakan satu stasiun (mis. item Lab untuk form Laboratorium).
     *
     * @return array<int, array{id: int|null, name: string, unit: string|null, referenceRange: string|null}>
     */
    public function examinationsFor(int $packageId, McuStation $station): array
    {
        $package = rescue(fn () => $this->api->cachedGet("mcu-packages/{$packageId}")->array(), [], false);
        $examinations = is_array($package['examinations'] ?? null) ? $package['examinations'] : [];
        $items = [];

        foreach ($examinations as $examination) {
            $text = implode(' ', [$examination['category']['unit']['name'] ?? '', $examination['category']['name'] ?? '', $examination['name'] ?? '']);

            if (is_array($examination) && $this->stationForText($text) === $station) {
                $items[] = [
                    'id' => isset($examination['id']) ? (int) $examination['id'] : null,
                    'name' => (string) ($examination['name'] ?? '-'),
                    'unit' => isset($examination['unit']) && $examination['unit'] !== '' ? (string) $examination['unit'] : null,
                    'referenceRange' => isset($examination['referenceRange']) && $examination['referenceRange'] !== '' ? (string) $examination['referenceRange'] : null,
                ];
            }
        }

        return $items;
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
    private function companyPackages(int $companyId): array
    {
        $rows = rescue(fn () => $this->api->cachedGet("companies/{$companyId}/mcu-packages")->array(), [], false);

        $options = [];
        $archivedIds = ArchivedMcuPackage::packageIds();

        foreach ($rows as $row) {
            if (! is_array($row) || ($row['status'] ?? 'ACTIVE') !== 'ACTIVE') {
                continue;
            }

            $package = $row['mcuPackage'] ?? $row['package'] ?? $row;
            $id = $row['mcuPackageId'] ?? $package['id'] ?? null;

            // Paket yang dihapus/nonaktif di master tidak ditawarkan walau kontraknya masih aktif.
            if ($id === null || in_array((int) $id, $archivedIds, true) || ($package['status'] ?? 'ACTIVE') !== 'ACTIVE') {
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
