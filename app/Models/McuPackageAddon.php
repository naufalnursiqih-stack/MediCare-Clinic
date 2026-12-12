<?php

namespace App\Models;

use Database\Factories\McuPackageAddonFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Pemeriksaan tambahan per paket MCU, diatur saat membuat/mengubah paket.
 *
 * @property int $id
 * @property int $mcu_package_id id paket di backend MEIDAC
 * @property bool $treadmill_enabled
 * @property string|null $treadmill_price
 * @property bool $visus_enabled
 * @property string|null $visus_price
 * @property bool $is_general paket umum/perorangan untuk pasien tanpa kontrak perusahaan
 * @property int|null $owner_company_id paket khusus milik satu perusahaan (id backend MEIDAC)
 * @property string|null $owner_company_name
 */
class McuPackageAddon extends Model
{
    /** @use HasFactory<McuPackageAddonFactory> */
    use HasFactory;

    protected $fillable = ['mcu_package_id', 'treadmill_enabled', 'treadmill_price', 'visus_enabled', 'visus_price', 'is_general', 'owner_company_id', 'owner_company_name'];

    protected function casts(): array
    {
        return [
            'mcu_package_id' => 'integer',
            'treadmill_enabled' => 'boolean',
            'treadmill_price' => 'decimal:2',
            'visus_enabled' => 'boolean',
            'visus_price' => 'decimal:2',
            'is_general' => 'boolean',
            'owner_company_id' => 'integer',
        ];
    }

    /**
     * Harga tambahan Treadmill yang bisa dipilih Front Office untuk satu paket (null = tidak tersedia).
     * Paket yang belum diatur tetap menawarkan treadmill dengan harga global (config/clinic.php).
     *
     * @return array{treadmill: float|null}
     */
    public static function pricesFor(?int $packageId): array
    {
        $addon = $packageId ? self::query()->where('mcu_package_id', $packageId)->first() : null;

        if ($addon === null) {
            return ['treadmill' => (float) config('clinic.treadmill_price')];
        }

        return ['treadmill' => $addon->treadmill_enabled ? (float) $addon->treadmill_price : null];
    }

    /**
     * Paket berisi pemeriksaan Visus (dicentang di checklist paket, tanpa biaya tambahan).
     */
    public static function includesVisus(?int $packageId): bool
    {
        return $packageId !== null && self::query()->where('mcu_package_id', $packageId)->where('visus_enabled', true)->exists();
    }

    /**
     * Id paket bertanda paket umum/perorangan.
     *
     * @return array<int, int>
     */
    public static function generalPackageIds(): array
    {
        return self::query()->where('is_general', true)->pluck('mcu_package_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Nama perusahaan pemilik per paket khusus perusahaan.
     *
     * @return array<int, string>
     */
    public static function ownerNames(): array
    {
        return self::query()
            ->whereNotNull('owner_company_id')
            ->get(['mcu_package_id', 'owner_company_id', 'owner_company_name'])
            ->mapWithKeys(fn (self $addon) => [$addon->mcu_package_id => $addon->owner_company_name ?? 'Perusahaan #'.$addon->owner_company_id])
            ->all();
    }

    /**
     * Id paket khusus milik perusahaan lain (tidak boleh ditawarkan ke perusahaan/pasien ini).
     *
     * @return array<int, int>
     */
    /**
     * Paket khusus milik perusahaan ini (diatur di form paket).
     *
     * @return array<int, int>
     */
    public static function packageIdsOwnedBy(int $companyId): array
    {
        return self::query()->where('owner_company_id', $companyId)->pluck('mcu_package_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function packageIdsOwnedByOthers(?int $companyId): array
    {
        return self::query()
            ->whereNotNull('owner_company_id')
            // Pemilik yang sudah dihapus tidak lagi mengunci paketnya.
            ->whereNotIn('owner_company_id', ArchivedCompany::companyIds())
            ->when($companyId !== null, fn ($query) => $query->where('owner_company_id', '!=', $companyId))
            ->pluck('mcu_package_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Simpan centang Visus. Paket yang belum punya pengaturan tetap menawarkan treadmill dengan harga global.
     */
    public static function setVisus(int $packageId, bool $isEnabled): void
    {
        $addon = self::query()->firstOrNew(['mcu_package_id' => $packageId], [
            'treadmill_enabled' => true,
            'treadmill_price' => config('clinic.treadmill_price'),
        ]);

        $addon->fill(['visus_enabled' => $isEnabled, 'visus_price' => null])->save();
    }

    /**
     * Pengaturan tambahan untuk form & detail paket. Paket baru atau yang belum diatur
     * mengikuti perilaku lama: treadmill tersedia dengan harga global.
     *
     * @return array{treadmillEnabled: bool, treadmillPrice: float|null, visusEnabled: bool, isGeneral: bool, ownerCompanyId: int|null, ownerCompanyName: string|null}
     */
    public static function formDataFor(?int $packageId): array
    {
        $addon = $packageId ? self::query()->where('mcu_package_id', $packageId)->first() : null;

        if ($addon === null) {
            return ['treadmillEnabled' => true, 'treadmillPrice' => (float) config('clinic.treadmill_price'), 'visusEnabled' => false, 'isGeneral' => false, 'ownerCompanyId' => null, 'ownerCompanyName' => null];
        }

        return [
            'treadmillEnabled' => $addon->treadmill_enabled,
            'treadmillPrice' => $addon->treadmill_price !== null ? (float) $addon->treadmill_price : null,
            'visusEnabled' => $addon->visus_enabled,
            'isGeneral' => $addon->is_general,
            'ownerCompanyId' => $addon->owner_company_id,
            'ownerArchived' => $addon->owner_company_id !== null && ArchivedCompany::isArchived($addon->owner_company_id),
            'ownerCompanyName' => $addon->owner_company_name,
        ];
    }
}
