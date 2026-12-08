<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Paket MCU yang dihapus dari CMS (dinonaktifkan di backend dan disembunyikan di sini).
 *
 * @property int $id
 * @property int $mcu_package_id id paket di backend MEIDAC
 * @property string|null $code
 * @property string|null $name
 * @property string|null $archived_by
 */
class ArchivedMcuPackage extends Model
{
    protected $fillable = ['mcu_package_id', 'code', 'name', 'archived_by'];

    protected function casts(): array
    {
        return ['mcu_package_id' => 'integer'];
    }

    /**
     * @return array<int, int>
     */
    public static function packageIds(): array
    {
        return self::query()->pluck('mcu_package_id')->all();
    }

    public static function isArchived(int $packageId): bool
    {
        return self::query()->where('mcu_package_id', $packageId)->exists();
    }
}
