<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Perusahaan yang dihapus dari CMS (dinonaktifkan di backend dan disembunyikan di sini).
 *
 * @property int $id
 * @property int $company_id id perusahaan di backend MEIDAC
 * @property string|null $code
 * @property string|null $name
 * @property string|null $archived_by
 */
class ArchivedCompany extends Model
{
    protected $fillable = ['company_id', 'code', 'name', 'archived_by'];

    protected function casts(): array
    {
        return ['company_id' => 'integer'];
    }

    /**
     * @return array<int, int>
     */
    public static function companyIds(): array
    {
        return self::query()->pluck('company_id')->all();
    }

    public static function isArchived(int $companyId): bool
    {
        return self::query()->where('company_id', $companyId)->exists();
    }

    /**
     * Buang perusahaan yang sudah dihapus dari daftar hasil backend.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public static function withoutArchived(array $items): array
    {
        $archived = self::companyIds();

        return array_values(array_filter($items, fn (array $item) => ! in_array((int) ($item['id'] ?? 0), $archived, true)));
    }
}
